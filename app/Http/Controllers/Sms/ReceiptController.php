<?php

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\Sms\Gateway;
use App\Models\Sms\Message;
use App\Services\Sms\Client;
use App\Services\Sms\Upkeep;
use Illuminate\Http\Request;

/**
 * The delivery receipt a provider posts back. A message becomes "delivered" only when the network says so here
 * (or when the status check of the gateway says so): being accepted by the API is not delivery.
 */
class ReceiptController extends Controller
{
    public function store(Request $request, string $token, Client $client)
    {
        $g = Gateway::where('webhook_token', $token)->first();
        abort_unless($g, 404);

        // some providers send many receipts at once as a list
        $items = $request->isJson() && array_is_list((array) $request->json()->all()) && $request->json()->all() ? $request->json()->all() : [$request->all()];
        $seen = 0;

        foreach ($items as $item) {
            if (blank($g->dlr_id_field) || blank($g->dlr_status_field)) {
                break;
            }
            $id = data_get($item, $g->dlr_id_field);
            $word = (string) data_get($item, $g->dlr_status_field);
            if (blank($g->dlr_id_field) || blank($g->dlr_status_field) || blank($id)) {
                continue;
            }
            $m = Message::where('gateway_id', $g->id)->where('provider_message_id', (string) $id)->first();
            $state = Client::read($g, $word);
            $client->log($g, $m?->id, 'receipt', 200, $client->redact($g, mb_substr('id ' . $id . ' status ' . $word . ($m ? '' : ' (no such message)'), 0, 300)));
            if ($m && $state) {
                Upkeep::apply($m, $state, 'Network status: ' . mb_substr($word, 0, 60));
                $seen++;
            }
        }

        return response()->json(['ok' => true, 'updated' => $seen]);
    }
}
