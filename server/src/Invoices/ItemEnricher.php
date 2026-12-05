<?php

declare(strict_types=1);

namespace Fleetbase\ExtendedServiceRates\Invoices;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * Ledger builds invoice lines from a purchased quote's items but drops each item's code. This
 * gives a line built from an Extended Service Rates quote its billing code and product, in the
 * line's meta, where accounting integrations read them.
 *
 * Plain queries on the Ledger and Fleet-Ops tables, so no model of either is needed. Ledger's
 * invoice items carry no company: it comes from their invoice, and every other row is read with
 * that company. A line is matched to its quote item by description and amount, duplicates by
 * their rank in id order, and takes the engine's quantity and unit amount when they add up.
 */
final class ItemEnricher
{
    public function __construct(private readonly ?LoggerInterface $log = null)
    {
    }

    /**
     * Never throws: a failure is logged and the line is left as Ledger made it.
     *
     * @param array<string, mixed> $item the saved line's attributes (uuid, invoice_uuid, description, amount, ...)
     */
    public function enrich(array $item): void
    {
        try {
            $this->run($item);
        } catch (\Throwable $e) {
            $this->warn('Invoice item enrichment failed.', $item, ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, mixed> $item
     */
    private function run(array $item): void
    {
        $uuid    = $this->text($item['uuid'] ?? null);
        $invoice = DB::table('ledger_invoices')->where('uuid', $this->text($item['invoice_uuid'] ?? null))->whereNull('deleted_at')->first();
        if ($uuid === '' || $invoice === null) {
            return;
        }
        $company = $this->text($invoice->company_uuid ?? null);
        $order   = DB::table('orders')->where('uuid', $this->text($invoice->order_uuid ?? null))->where('company_uuid', $company)->first();
        if ($company === '' || $order === null || $this->text($order->payload_uuid ?? null) === '') {
            return;
        }

        // The latest purchase of the order's payload; the order itself isn't attached to it yet
        // while Ledger builds the invoice.
        $rate = DB::table('purchase_rates')->where('company_uuid', $company)->where('payload_uuid', $order->payload_uuid)
            ->whereNull('deleted_at')->orderByDesc('created_at')->orderByDesc('id')->first();
        $quote = $rate === null ? null : DB::table('service_quotes')
            ->where('uuid', $this->text($rate->service_quote_uuid ?? null))->where('company_uuid', $company)->first();
        if ($quote === null) {
            return;
        }
        $meta  = $this->decode($quote->meta ?? null);
        $rates = $meta['extended_service_rates'] ?? null;
        if (is_array($rates) === false) {
            return;
        }

        // Ledger's lines come in the quote items' id order, but not necessarily one for one, so a line
        // is the (k+1)-th quote item with its own description and amount, k being the earlier lines
        // of the invoice with that same pair. Duplicates that differ only in code stay ambiguous.
        $key  = $this->text($item['description'] ?? null) . "\0" . $this->amount($item['amount'] ?? null);
        $seen = 0;
        foreach (DB::table('ledger_invoice_items')->where('invoice_uuid', $invoice->uuid)->whereNull('deleted_at')->orderBy('id')->get(['uuid', 'description', 'amount']) as $line) {
            if ($line->uuid === $uuid) {
                break;
            }
            $seen += $this->text($line->description) . "\0" . $this->amount($line->amount) === $key ? 1 : 0;
        }
        $match = null;
        $at    = 0;
        foreach (DB::table('service_quote_items')->where('service_quote_uuid', $quote->uuid)->whereNull('deleted_at')->orderBy('id')->get() as $i => $candidate) {
            if ($this->text($candidate->details ?? $candidate->code ?? 'Service charge') . "\0" . $this->amount($candidate->amount ?? null) === $key && $seen-- === 0) {
                $match = $candidate;
                $at    = $i;
                break;
            }
        }
        if ($match === null) {
            $this->warn('Invoice item does not match its quote item; left untouched.', $item, ['quote_uuid' => $quote->uuid]);

            return;
        }

        $quoted = $rates['lines'] ?? null;
        $line   = is_array($quoted) ? ($quoted[$at] ?? null) : null;
        $update = ['billing_code' => $this->text($match->code ?? null)];
        if (is_array($line) && isset($line['product'], $line['name'])) {
            $update['product'] = ['name' => $this->text($line['name']), 'code' => $this->text($line['product'])];
        }
        $current = DB::table('ledger_invoice_items')->where('uuid', $uuid)->value('meta');
        $values  = ['meta' => json_encode($update + $this->decode($current))];

        // Ledger makes every line quantity 1 at the full amount; the engine's split replaces that
        // only while nobody has changed the line, and only when it adds up to the amount.
        $amount   = $this->amount($item['amount'] ?? null);
        $quantity = is_array($line) ? $this->amount($line['quantity'] ?? null) : 0;
        $unit     = is_array($line) ? $this->amount($line['unit_amount'] ?? null) : 0;
        if ($quantity > 1 && $quantity * $unit === $amount) {
            $split = DB::table('ledger_invoice_items')->where('uuid', $uuid)->where('quantity', 1)->where('unit_price', $amount)
                ->update($values + ['quantity' => $quantity, 'unit_price' => $unit]);
            if ($split > 0) {
                return;
            }
        }
        DB::table('ledger_invoice_items')->where('uuid', $uuid)->update($values);
    }

    private function amount(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @return array<mixed>
     */
    private function decode(mixed $json): array
    {
        $value = is_string($json) ? json_decode($json, true) : null;

        return is_array($value) ? $value : [];
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $more
     */
    private function warn(string $message, array $item, array $more = []): void
    {
        $context = ['item_uuid' => $item['uuid'] ?? null, 'invoice_uuid' => $item['invoice_uuid'] ?? null] + $more;
        try {
            ($this->log ?? Log::channel('ledger'))->warning('[ExtendedServiceRates] ' . $message, $context);
        } catch (\Throwable) {
            // Logging must not break invoicing.
        }
    }
}
