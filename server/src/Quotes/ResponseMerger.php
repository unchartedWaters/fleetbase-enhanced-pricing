<?php

namespace Fleetbase\ExtendedServiceRates\Quotes;

use Illuminate\Http\Request;

/**
 * Adds Extended Service Rates to a Fleet-Ops quote response and changes nothing else. A body it
 * cannot place the entry in comes back as null: the caller then leaves the response alone.
 */
final class ResponseMerger
{
    public const SERVICE_ID = 'extended-service-rates';
    public const NAME       = 'Extended Service Rates';

    /**
     * False when the request asked for something else: a built-in service rate, one best quote
     * (the answer is then a single object, not a list) or an integrated vendor's quotes.
     */
    public function wants(Request $request): bool
    {
        $service = $request->input('service');
        $listed  = $service === null || $service === '' || $service === 'all' || $service === self::SERVICE_ID;

        return $listed && !$request->boolean('single') && !$request->filled('facilitator');
    }

    /** True when the body is a list (or a resource collection's data list) an entry can join. */
    public function fits(string $body): bool
    {
        return $this->append($body, [], false) !== null;
    }

    /**
     * @param 'internal'|'api'     $kind  Fleet-Ops' plain list, or the public API's resource collection
     * @param array<string, mixed> $quote QuoteSink::render
     */
    public function withQuote(Request $request, string $kind, string $body, array $quote): ?string
    {
        if ($kind === 'api') {
            // The public resource names a quote by its public id and shows who owns it by service_rate / facilitator.
            $quote = ['id' => $quote['public_id'] ?? null, 'service_rate' => null, 'facilitator' => null] + array_diff_key($quote, ['uuid' => 1, 'public_id' => 1]);
        }

        return $this->append($body, $quote, $request->input('service') === self::SERVICE_ID);
    }

    /** The service rate dropdown's entry; it has no service area or zone, so it fits every route. */
    public function withRateEntry(string $body): ?string
    {
        return $this->append($body, [
            'id'           => self::SERVICE_ID,
            'uuid'         => self::SERVICE_ID,
            'public_id'    => self::SERVICE_ID,
            'service_name' => self::NAME,
        ], false);
    }

    /** @param array<string, mixed> $entry */
    private function append(string $body, array $entry, bool $only): ?string
    {
        $data    = json_decode($body); // objects stay objects, so an empty {} is not rewritten as []
        $entry   = json_decode((string) json_encode($entry));
        $wrapped = $data instanceof \stdClass && isset($data->data) && is_array($data->data);
        $list    = $wrapped ? $data->data : $data;
        if (!is_array($list) || !array_is_list($list)) {
            return null;
        }

        $list = $only ? [$entry] : [...$list, $entry];
        if ($wrapped) {
            $data->data = $list;
            $list       = $data;
        }

        return json_encode($list) ?: null;
    }
}
