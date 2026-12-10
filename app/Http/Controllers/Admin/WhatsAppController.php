<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\WhatsApp\SenderBotService;
use App\Services\WhatsApp\WazinderService;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Throwable;

class WhatsAppController extends Controller
{
    public function __construct(
        protected WhatsAppGateway $whatsApp,
        protected SenderBotService $senderBot
    ) {}

    public function index(): View
    {
        return view('admin.whatsapp.index', [
            'configured' => $this->whatsApp->isConfigured(),
            // Wazinder pairs numbers in its own dashboard; null means we pair them here
            'dashboardUrl' => $this->whatsApp instanceof WazinderService ? $this->whatsApp->dashboardUrl() : null,
        ]);
    }

    public function status(): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $this->whatsApp->status());
        } catch (Throwable $e) {
            return $this->unreachable($e);
        }
    }

    /**
     * Pairing starts by deleting the current session, so it refuses while a number is
     * linked or a paired session is only reconnecting, unless the admin confirms.
     */
    public function connect(Request $request): JsonResponse
    {
        $this->abortUnlessPairedHere();

        try {
            if (! $request->boolean('force')) {
                $status = $this->senderBot->status();

                if ($status['state'] === 'connected') {
                    return response()->json(['ok' => false, 'state' => 'connected', 'message' => __('admin.whatsapp.already_connected')], 409);
                }

                if ($status['state'] === 'reconnecting') {
                    return response()->json(['ok' => false, 'state' => 'reconnecting', 'needs_confirm' => true, 'message' => __('admin.whatsapp.repair_confirm')], 409);
                }
            }

            Cache::forget('whatsapp.linked_phone');

            return response()->json(['ok' => true, 'qr' => $this->senderBot->startPairing()]);
        } catch (Throwable $e) {
            return $this->unreachable($e);
        }
    }

    public function disconnect(): JsonResponse
    {
        $this->abortUnlessPairedHere();

        try {
            $this->senderBot->disconnect();
            Cache::forget('whatsapp.linked_phone');

            return response()->json(['ok' => true]);
        } catch (Throwable $e) {
            return $this->unreachable($e);
        }
    }

    /**
     * Drops the current session for a fresh one, for a session Senderbot keeps but
     * the panel cannot see or delete.
     */
    public function reset(): JsonResponse
    {
        $this->abortUnlessPairedHere();

        try {
            $this->senderBot->resetSession();
            Cache::forget('whatsapp.linked_phone');

            return response()->json(['ok' => true, 'qr' => $this->senderBot->startPairing()]);
        } catch (Throwable $e) {
            return $this->unreachable($e);
        }
    }

    private function abortUnlessPairedHere(): void
    {
        abort_unless($this->whatsApp instanceof SenderBotService, 404);
    }

    private function unreachable(Throwable $e): JsonResponse
    {
        report($e);

        return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
    }
}
