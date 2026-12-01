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
 * that company. Ledger copies the quote's items in id order, one line each, so a line is the
 * quote item at its own position, and only when description and amount agree too.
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

        $lines = DB::table('ledger_invoice_items')->where('invoice_uuid', $invoice->uuid)->whereNull('deleted_at')->orderBy('id')->pluck('uuid')->all();
        $at    = array_search($uuid, $lines, true);
        $items = DB::table('service_quote_items')->where('service_quote_uuid', $quote->uuid)->whereNull('deleted_at')->orderBy('id')->get()->all();
        $match = $at === false ? null : ($items[$at] ?? null);
        if ($match === null || $this->text($match->details ?? $match->code ?? 'Service charge') !== $this->text($item['description'] ?? null)
            || $this->amount($match->amount ?? null) !== $this->amount($item['amount'] ?? null)) {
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
        DB::table('ledger_invoice_items')->where('uuid', $uuid)->update(['meta' => json_encode($update + $this->decode($current))]);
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
