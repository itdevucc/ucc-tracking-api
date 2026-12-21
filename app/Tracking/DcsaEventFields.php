<?php

namespace App\Tracking;

class DcsaEventFields
{
    public static function equipmentReference(array $event): ?string
    {

        if (filled($event['equipmentReference'] ?? null)) {

            return $event['equipmentReference'];

        }

        $equipment = self::referenceValues($event, ['EQ']);

        return count($equipment) === 1 ? $equipment[0] : null;

    }

    public static function transportDocuments(array $event): array
    {

        return self::referenceValues($event, ['TRD', 'BOL', 'BL']);

    }

    private static function referenceValues(array $event, array $types): array
    {

        $values = [];

        foreach (['documentReferences', 'references'] as $field) {

            $references = $event[$field] ?? [];

            if (! is_array($references)) {

                continue;

            }

            foreach (array_is_list($references) ? $references : [$references] as $reference) {

                $type = $reference['documentReferenceType'] ?? $reference['referenceType'] ?? $reference['type'] ?? '';

                $value = $reference['documentReferenceValue'] ?? $reference['referenceValue'] ?? $reference['value'] ?? null;

                if (is_string($type) && in_array(strtoupper($type), $types, true) && is_scalar($value) && filled($value)) {

                    $values[] = trim((string) $value);

                }

            }

        }

        $values = array_unique($values);

        sort($values, SORT_STRING);

        return $values;

    }

    public static function location(array $event): array
    {

        $call = is_array($event['transportCall'] ?? null) ? $event['transportCall'] : [];

        $nested = is_array($call['location'] ?? null) ? $call['location'] : [];

        $explicit = is_array($event['eventLocation'] ?? null) ? $event['eventLocation'] : [];

        $data = array_replace($nested, $explicit);

        $port = '';

        foreach ([$data, $event, $call] as $source) {

            $candidate = $source['UNLocationCode'] ?? $source['unLocationCode'] ?? '';

            if (filled($candidate)) {

                $port = strtoupper(trim((string) $candidate));

                break;

            }

        }

        $terminal = data_get($data, 'facility.SMDGCode');

        foreach ([$explicit, $nested, $call] as $source) {

            if (! filled($terminal) && strtoupper((string) ($source['facilityCodeListProvider'] ?? '')) === 'SMDG') {

                $terminal = $source['facilityCode'] ?? null;

            }

        }

        return [
            'un_location_code' => $port,
            'facility_smdg_code' => filled($terminal) ? strtoupper(trim((string) $terminal)) : null,
            'name' => trim((string) ($data['locationName'] ?? $call['locationName'] ?? '')),
            'country_code' => $data['countryCode'] ?? $call['countryCode'] ?? ($port ? substr($port, 0, 2) : null),
        ];

    }

    public static function code(array $event): string
    {

        return match (strtoupper((string) ($event['eventType'] ?? 'UNKNOWN'))) {

            'EQUIPMENT' => $event['equipmentEventTypeCode'] ?? 'UNKNOWN',
            'TRANSPORT' => $event['transportEventTypeCode'] ?? 'UNKNOWN',
            'SHIPMENT' => $event['shipmentEventTypeCode'] ?? 'UNKNOWN',
            default => 'UNKNOWN',

        };

    }

    public static function description(array $event, ?string $fallback): ?string
    {

        foreach (['description', 'eventTypeDescription'] as $field) {

            if (is_string($event[$field] ?? null) && filled($event[$field])) {

                return $event[$field];

            }

        }

        return $fallback;

    }
}
