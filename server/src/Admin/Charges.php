<?php

namespace Fleetbase\ExtendedServiceRates\Admin;

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\ManualCharge;
use Fleetbase\ExtendedServiceRates\Models\Settings;
use Fleetbase\ExtendedServiceRates\Pricing\LineBook;
use Fleetbase\ExtendedServiceRates\Pricing\ManualChargeInput;
use Fleetbase\ExtendedServiceRates\Pricing\ManualCharges;
use Fleetbase\ExtendedServiceRates\Pricing\OrderContext;
use Fleetbase\ExtendedServiceRates\Pricing\PricingFailed;
use Fleetbase\ExtendedServiceRates\Pricing\PricingRequest;
use Fleetbase\ExtendedServiceRates\Pricing\RequestResolver;
use Fleetbase\ExtendedServiceRates\Profile\Problem;
use Fleetbase\ExtendedServiceRates\Profile\ProfileReferences as R;
use Fleetbase\ExtendedServiceRates\Store\PricingStore;
use Fleetbase\ExtendedServiceRates\Store\StoreContext;
use Fleetbase\ExtendedServiceRates\Store\StoreRefused;
use Fleetbase\ExtendedServiceRates\Support\Exact;
use Illuminate\Support\Facades\Config;

/**
 * An order's manual charges, as the console adds, removes and lists them.
 *
 * A charge is priced when it is added, by the engine's own manual charge rules, from what pricing
 * will use for the order's customer: the current version of the customer's profile, the customer's
 * overrides and the live dated changes that still fit on the pricing date. The pricing date is the
 * order's pickup time (scheduled_at, else created_at) on the clock of the timezone the caller sends
 * (the pickup place's, which nothing here looks up), or the profile's scheduling timezone when none is sent.
 * The charge keeps the version's uuid and the amount, which it bills from then on. The order's
 * customer is its customer_uuid when customer_type is a Fleet-Ops contact; a vendor's order, or a
 * customer not set up for pricing, has no profile, so the order takes no charge.
 */
final class Charges
{
    /**
     * What Fleet-Ops stores in orders.customer_type for a contact.
     */
    public const CONTACT = 'Fleetbase\\FleetOps\\Models\\Contact';

    private const NOTE_MAX = 255;

    private readonly StoreContext $context;

    private readonly PricingStore $store;

    private readonly Names $names;

    /**
     * @param (callable(): \DateTimeImmutable)|null $clock
     */
    public function __construct(private readonly string $company, ?callable $clock = null)
    {
        $this->context = new StoreContext($company, $clock);
        $this->store   = new PricingStore($company, $clock);
        $this->names   = new Names($company);
    }

    /**
     * The order's charges, removed ones too, newest first.
     *
     * @return array{charges: list<array<string, mixed>>}
     */
    public function list(string $orderUuid): array
    {
        $this->context->order($orderUuid) ?? throw AdminRefused::notFound();
        $query = ManualCharge::ofCompany($this->company)->where('order_uuid', $orderUuid);
        $query->getQuery()->orderByDesc('added_at')->orderBy('uuid');
        $all   = ManualCharge::listOf($query);
        $users = $this->names->users(array_merge(
            array_map(static fn (ManualCharge $charge) => $charge->added_by_uuid, $all),
            array_map(static fn (ManualCharge $charge) => $charge->removed_by_uuid, $all),
        ));

        return ['charges' => array_map(fn (ManualCharge $charge): array => $this->charge($charge, $users), $all)];
    }

    /**
     * @param array<string, mixed> $input charge_key, timezone (optional), quantity, amount, line_name, note
     *
     * @return array<string, mixed>
     */
    public function add(string $orderUuid, array $input, ?string $userUuid): array
    {
        $key      = $input['charge_key'] ?? null;
        $timezone = $input['timezone'] ?? null;
        $quantity = $input['quantity'] ?? null;
        $amount   = $input['amount'] ?? null;
        if (is_string($key) === false || $key === '') {
            throw AdminRefused::invalid('field-required', [], 'charge_key');
        }
        if ($timezone !== null && is_string($timezone) === false) {
            throw AdminRefused::invalid('field-invalid', [], 'timezone');
        }
        if ($quantity !== null && (is_int($quantity) || is_float($quantity) || is_string($quantity)) === false) {
            throw AdminRefused::invalid('field-invalid', [], 'quantity');
        }
        if ($amount !== null && is_int($amount) === false) {
            throw AdminRefused::invalid('field-invalid', [], 'amount');
        }
        $lineName = self::text($input, 'line_name', LineBook::MAX_NAME);
        $note     = self::text($input, 'note', self::NOTE_MAX);

        $add = function () use ($orderUuid, $key, $timezone, $quantity, $amount, $lineName, $note, $userUuid): ManualCharge {
            $order    = $this->context->order($orderUuid) ?? throw AdminRefused::notFound();
            $contact  = $order->customer_uuid ?? null;
            $customer = is_string($contact) && self::isContact($order->customer_type ?? null)
                ? Customer::firstOf(Customer::ofCompany($this->company)->where('customer_uuid', $contact))
                : null;
            $profile  = $customer?->effectiveProfile() ?? Settings::defaultProfile($this->company);
            if ($profile === null) {
                throw AdminRefused::invalid('order-not-priced');
            }
            // Version saves and charge adds take this lock in turn, so the version read here is the
            // one the charge is priced from, and two adds at once can't pass the limit of 20.
            $locked   = $this->context->lock($profile);
            $state    = new ProfileState($this->context, $locked);
            $version  = $locked->currentVersion() ?? throw AdminRefused::invalid('profile-unreadable');
            $zone     = $timezone === null || $timezone === ''
                ? R::text($state->normalized['scheduling_timezone'])
                : $timezone;
            $labels   = $customer === null ? [] : [
                'customer' => $this->names->customers([$customer->customer_uuid])[$customer->customer_uuid] ?? '',
            ];

            try {
                $resolved = (new RequestResolver())->resolve(new PricingRequest(
                    profile: $state->definition,
                    serviceRate: '',
                    pickupAt: $this->pickupAt($order),
                    timezone: $zone,
                    overrides: $customer?->overrides ?? [],
                    datedChanges: $state->fittingChanges(),
                    labels: $labels,
                ));
                $context = new OrderContext($resolved['profile'], [], $resolved['local'], $labels, null);
                $line    = (new ManualCharges($context))->line(ManualChargeInput::new($key, $quantity, $amount));
                // A line over the largest amount would stop the order pricing, so it isn't stored.
                $context->book->add([[...$line, 'quantity' => 1, 'source' => 'manual_charge:' . $key]]);
            } catch (PricingFailed $failed) {
                throw self::refusal($failed);
            }

            try {
                return $this->store->addManualCharge($orderUuid, $version, [
                    'charge_key' => $key,
                    'product'    => $line['product'],
                    'quantity'   => Exact::canonical($quantity),
                    'amount'     => $line['unit'],
                    'line_name'  => $lineName ?? $line['name'],
                    'note'       => $note,
                ], $userUuid);
            } catch (StoreRefused $refused) {
                throw AdminRefused::fromStore($refused);
            }
        };
        $charge = $this->context->transaction($add);

        return $this->charge($charge, $this->names->users([$userUuid]));
    }

    /**
     * @return array<string, mixed>
     */
    public function remove(string $uuid, ?string $userUuid): array
    {
        $charge = ManualCharge::firstOf(ManualCharge::ofCompany($this->company)->whereKey($uuid))
            ?? throw AdminRefused::notFound();
        try {
            $removed = $this->store->removeManualCharge($charge, $userUuid);
        } catch (StoreRefused $refused) {
            throw AdminRefused::fromStore($refused);
        }

        return $this->charge($removed, $this->names->users([$removed->added_by_uuid, $userUuid]));
    }

    /**
     * @param array<string, string> $users
     *
     * @return array<string, mixed>
     */
    private function charge(ManualCharge $charge, array $users): array
    {
        return [
            'uuid'                 => $charge->uuid,
            'order_uuid'           => $charge->order_uuid,
            'charge_key'           => $charge->charge_key,
            'product'              => $charge->product,
            'quantity'             => Exact::canonical($charge->quantity),
            'amount'               => $charge->amount,
            'line_name'            => $charge->line_name,
            'note'                 => $charge->note,
            'profile_version_uuid' => $charge->profile_version_uuid,
            'state'                => $charge->removed_at === null ? 'active' : 'removed',
            'added_at'             => Changes::time($charge->added_at),
            'added_by'             => Names::person($charge->added_by_uuid, $users),
            'removed_at'           => Changes::time($charge->removed_at),
            'removed_by'           => Names::person($charge->removed_by_uuid, $users),
        ];
    }

    /**
     * The order's pickup time: scheduled_at, else created_at, which Fleet-Ops stores in the
     * application timezone; the time now for a row with neither.
     */
    private function pickupAt(object $order): \DateTimeImmutable
    {
        $stored = $order->scheduled_at ?? $order->created_at ?? null;
        if (is_string($stored) === false || $stored === '') {
            return $this->context->now();
        }
        $zone = Config::get('app.timezone', 'UTC');

        try {
            return new \DateTimeImmutable($stored, new \DateTimeZone(is_string($zone) ? $zone : 'UTC'));
        } catch (\Exception) {
            throw AdminRefused::invalid('order-not-priced');
        }
    }

    private static function isContact(mixed $type): bool
    {
        return is_string($type) && ltrim($type, '\\') === self::CONTACT;
    }

    /**
     * An optional text field: null when left out or empty.
     *
     * @param array<string, mixed> $input
     */
    private static function text(array $input, string $field, int $max): ?string
    {
        $value = $input[$field] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value) === false) {
            throw AdminRefused::invalid('field-invalid', [], $field);
        }
        if (mb_strlen($value) > $max) {
            throw AdminRefused::invalid('text-too-long', ['max' => $max], $field);
        }

        return $value;
    }

    /**
     * What stopped the pricing, at the field it is about when it is about one.
     */
    private static function refusal(PricingFailed $failed): AdminRefused
    {
        $path = match (true) {
            str_contains($failed->key, 'timezone')      => 'timezone',
            str_contains($failed->key, 'quantity')      => 'quantity',
            str_contains($failed->key, 'amount')        => 'amount',
            str_contains($failed->key, 'manual-charge') => 'charge_key',
            default                                     => '',
        };

        return AdminRefused::problems([new Problem($path, $failed->key, $failed->params)]);
    }
}
