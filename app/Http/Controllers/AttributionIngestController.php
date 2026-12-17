<?php

namespace App\Http\Controllers;

use App\Models\IngestionReceipt;
use App\Services\Ingestion\L5AttributionIngestionService;
use App\Services\Support\ContractSigner;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;

class AttributionIngestController extends Controller
{
    public function ingest(Request $request)
    {
        $body = (string) $request->getContent();
        $maxBytes = 1024 * (int) config('ytauto.integration.attribution_ingest.max_body_kb', 128);
        if (strlen($body) > $maxBytes) {
            return response()->json(['error' => 'Payload too large'], 413);
        }

        $secret = (string) config('ytauto.integration.attribution_ingest.secret', env('L6_ATTRIBUTION_INGEST_SECRET', ''));
        $required = (bool) config('ytauto.integration.attribution_ingest.require_signature', true) || $secret !== '';
        if ($required) {
            if ($secret === '') {
                return response()->json(['error' => 'Ingest signature required but secret not configured'], 401);
            }
            try {
                app(ContractSigner::class)->verify([
                    ContractSigner::TIMESTAMP_HEADER => $request->header(ContractSigner::TIMESTAMP_HEADER),
                    ContractSigner::SIGNATURE_HEADER => $request->header(ContractSigner::SIGNATURE_HEADER),
                ], $body, $secret, (int) config('ytauto.integration.attribution_ingest.timestamp_ttl_seconds', 300));
            } catch (InvalidArgumentException $e) {
                return response()->json(['error' => $e->getMessage()], 401);
            }
        }

        $input = json_decode($body, true);
        if (!is_array($input)) {
            return response()->json(['error' => 'Invalid JSON'], 422);
        }
        $items = isset($input['events']) && is_array($input['events']) ? $input['events'] : [$input];
        $svc = app(L5AttributionIngestionService::class);
        $results = [];
        $accepted = 0; $duplicates = 0; $rejected = 0;
        foreach ($items as $item) {
            if (!is_array($item)) { $rejected++; $results[]=['ok'=>false,'error'=>'item_not_object']; continue; }
            $eventId = (string) ($item['event_id'] ?? '');
            try {
                $res = $svc->ingest($item, 'l5');
                IngestionReceipt::updateOrCreate(
                    ['dedupe_key' => $res['dedupe_key']],
                    ['source_system'=>'l5','contract'=>(string)($item['contract'] ?? ''),'event_id'=>$eventId,'status'=>$res['idempotent'] ? 'duplicate' : 'accepted','meta'=>['event'=>$res],'received_at'=>now()]
                );
                $res['idempotent'] ? $duplicates++ : $accepted++;
                $results[] = $res;
            } catch (\Throwable $e) {
                $rejected++;
                $results[] = ['ok'=>false,'event_id'=>$eventId,'error'=>$e->getMessage()];
            }
        }

        $status = $rejected > 0 && ($accepted + $duplicates) === 0 ? 422 : 200;
        return response()->json([
            'ok' => $rejected === 0,
            'accepted' => $accepted,
            'duplicates' => $duplicates,
            'rejected' => $rejected,
            'results' => $results,
        ], $status);
    }
}
