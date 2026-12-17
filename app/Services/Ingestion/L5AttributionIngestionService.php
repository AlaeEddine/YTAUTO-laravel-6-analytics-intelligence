<?php

namespace App\Services\Ingestion;

use App\Models\SocialAttributionEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class L5AttributionIngestionService
{
    public const CONTRACT = 'ytautomation.l5.attribution.v1';
    public const ALLOWED_METRICS = ['l5.redirect.clicks.raw', 'l5.redirect.clicks.unique'];

    public function ingest(array $payload, string $source = 'l5'): array
    {
        $validator = Validator::make($payload, [
            'contract' => ['required', 'string', 'in:' . self::CONTRACT],
            'event_id' => ['required', 'string', 'max:191'],
            'campaign_id' => ['required'],
            'content_id' => ['nullable'],
            'platform' => ['required', 'string', 'max:32'],
            'metric_type' => ['required', 'string', 'in:' . implode(',', self::ALLOWED_METRICS)],
            'metric_value' => ['required', 'numeric', 'min:0'],
            'metric_date' => ['required', 'date'],
            'collected_at' => ['required', 'date'],
            'provenance' => ['required', 'array'],
        ]);
        if ($validator->fails()) {
            throw new InvalidArgumentException('Invalid L5 attribution payload: ' . json_encode($validator->errors()->toArray()));
        }

        if (str_starts_with($payload['metric_type'], 'youtube.')) {
            throw new InvalidArgumentException('YouTube metrics are not allowed in L5 attribution contract');
        }

        $dedupe = hash('sha256', implode('|', [
            $source,
            $payload['contract'],
            $payload['event_id'],
            $payload['campaign_id'],
            (string)($payload['content_id'] ?? ''),
            $payload['platform'],
            $payload['metric_type'],
            $payload['metric_date'],
        ]));

        $event = SocialAttributionEvent::firstOrCreate(
            ['dedupe_key' => $dedupe],
            [
                'source_system' => $source,
                'contract_version' => $payload['contract'],
                'event_type' => 'attribution_metric',
                'platform' => $payload['platform'],
                'campaign_id' => (string) $payload['campaign_id'],
                'content_id' => isset($payload['content_id']) ? (string) $payload['content_id'] : null,
                'metric_date' => Carbon::parse($payload['metric_date'])->toDateString(),
                'metric_type' => $payload['metric_type'],
                'metric_value' => $payload['metric_value'],
                'collected_at' => Carbon::parse($payload['collected_at']),
                'payload' => $payload,
                'provenance' => $payload['provenance'],
                'ingested_at' => now(),
            ]
        );

        return [
            'ok' => true,
            'idempotent' => ! $event->wasRecentlyCreated,
            'dedupe_key' => $dedupe,
            'id' => $event->id,
        ];
    }
}
