<?php

namespace VisitorQuery\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use VisitorQuery\Laravel\Data\Webhook;
use VisitorQuery\Laravel\Events\DetectionReceived;

class WebhookController
{
    public function __invoke(Request $request): JsonResponse
    {
        // VisitorQuery counts anything but a 200 as a failed delivery.
        if ($request->json('type') !== Webhook::PROXY_VPN_DETECT) {
            return new JsonResponse(['status' => 'ignored']);
        }

        // A score is left out when no check of that kind contributed to it.
        $validator = Validator::make($request->json()->all(), [
            'data.id' => ['required', 'string'],
            'data.backend_session_id' => ['required', 'string'],
            'data.client_session_id' => ['required', 'string'],
            'data.ip_address' => ['required', 'ip'],
            'data.confidence' => ['present', 'array'],
            'data.confidence.proxy_vpn' => ['numeric', 'between:0,1'],
            'data.confidence.bot' => ['numeric', 'between:0,1'],
        ]);

        // Not $request->validate(): VisitorQuery sends no Accept header, so
        // that would answer with a redirect.
        if ($validator->fails()) {
            return new JsonResponse(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $data = $validator->validated()['data'];

        event(new DetectionReceived(
            $data['id'],
            $data['backend_session_id'],
            $data['client_session_id'],
            $data['ip_address'],
            (float) ($data['confidence']['proxy_vpn'] ?? 0),
            (float) ($data['confidence']['bot'] ?? 0),
        ));

        return new JsonResponse(['status' => 'ok']);
    }
}
