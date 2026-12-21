<?php

namespace App\Services\WhatsApp;

use Exception;

/**
 * The WhatsApp service that sends sign-in codes and order messages.
 * Which one is used is chosen by WHATSAPP_PROVIDER.
 */
interface WhatsAppGateway
{
    public function isConfigured(): bool;

    /**
     * @return array{exists: bool, connected: bool, state: string, status: string, phone: ?string, name: ?string, last_disconnect: ?string}
     * @throws Exception
     */
    public function status(): array;

    /**
     * Whether the given phone has sent us a message containing $needle since $since (Unix time).
     *
     * @throws Exception
     */
    public function hasIncomingText(string $phone, string $needle, int $since = 0): bool;

    /**
     * Like hasIncomingText(), but only when the message came from $phone's own chat, so
     * WhatsApp itself has vouched for who sent it. An anonymous "@lid" sender never counts.
     *
     * @throws Exception
     */
    public function hasIncomingTextFromPhone(string $phone, string $needle, int $since = 0): bool;

    /**
     * @throws Exception
     */
    public function sendText(string $phone, string $text): void;
}
