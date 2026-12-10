<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\WazinderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Throwable;

class UseWazinder extends Command
{
    protected $signature = 'whatsapp:use-wazinder';

    protected $description = 'Switch WhatsApp sending to Wazinder after checking the linked number';

    public function handle(WazinderService $wazinder): int
    {
        $key = trim((string) $this->secret('Wazinder API key (waz_...)'));
        $secret = trim((string) $this->secret('Webhook signing secret'));
        $phone = preg_replace('/\D/', '', (string) $this->ask('The linked WhatsApp number, e.g. 201001234567'));

        if ($key === '' || $secret === '' || $phone === '') {
            $this->error('All three are required. Nothing was changed.');

            return self::FAILURE;
        }

        config([
            'services.wazinder.key' => $key,
            'services.wazinder.webhook_secret' => $secret,
            'services.wazinder.phone' => $phone,
        ]);

        // Never switch to a number that cannot send: customers could not sign in
        try {
            $status = $wazinder->status();
        } catch (Throwable $e) {
            $this->error($e->getMessage().' Nothing was changed.');

            return self::FAILURE;
        }

        if (! $status['connected']) {
            $this->error("The number \"{$wazinder->sessionId()}\" is not connected (status: {$status['status']}). Scan its QR in Wazinder first. Nothing was changed.");

            return self::FAILURE;
        }

        $this->writeEnv([
            'WHATSAPP_PROVIDER' => 'wazinder',
            'WAZINDER_API_KEY' => $key,
            'WAZINDER_WEBHOOK_SECRET' => $secret,
            'WAZINDER_PHONE' => $phone,
        ]);

        Artisan::call('config:clear');
        Cache::forget('whatsapp.linked_phone');

        $this->info('Done: WhatsApp now goes through Wazinder. To go back, set WHATSAPP_PROVIDER=senderbot in .env.');

        return self::SUCCESS;
    }

    private function writeEnv(array $values): void
    {
        $path = $this->laravel->environmentFilePath();
        $env = (string) file_get_contents($path);

        foreach ($values as $name => $value) {
            $line = $name.'="'.addcslashes($value, '"\\$').'"';
            $env = preg_match("/^{$name}=.*$/m", $env)
                ? preg_replace_callback("/^{$name}=.*$/m", fn () => $line, $env)
                : rtrim($env, "\n")."\n".$line."\n";
        }

        file_put_contents($path, $env);
    }
}
