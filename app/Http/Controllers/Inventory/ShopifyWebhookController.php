<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Inventory\Services\InventoryStockSync;
use App\Inventory\ShopifyWebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopifyWebhookController extends Controller
{
    public function __invoke(Request $request, InventoryStockSync $stock): JsonResponse
    {
        $body = $request->getContent();
        $hmac = (string) $request->header('X-Shopify-Hmac-Sha256', '');
        if (! ShopifyWebhookSignature::matches($body, $hmac)) {
            return response()->json(['ok' => false, 'message' => 'Shopify signature did not match.'], 401);
        }

        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            return response()->json(['ok' => false, 'message' => 'Shopify did not send a JSON order.'], 400);
        }

        $topic = strtolower(trim((string) $request->header('X-Shopify-Topic', '')));
        $webhookId = trim((string) $request->header('X-Shopify-Webhook-Id', ''));
        if ($webhookId === '') {
            $webhookId = hash('sha256', $topic.'|'.$body);
        }

        $result = $stock->apply($webhookId, $topic, $payload);

        return response()->json([
            'ok' => true,
            'duplicate' => $result['duplicate'],
            'changes' => $result['changes'],
        ]);
    }
}
