<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Support\Platform;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/** The companies that carry an automatic message. Their accounts belong to this product alone; the numbers and phones of the website are never used. */
final class Carrier
{
    private const NEEDED = ['sms' => ['url', 'method', 'fields'], 'whatsapp' => ['phone_id', 'template', 'language']];

    public const FIELDS = ['sms' => ['url', 'method', 'fields', 'ok', 'sender'], 'whatsapp' => ['phone_id', 'template', 'language']];

    public static function ready(string $channel): bool
    {
        if ($channel === 'email') {
            return ! in_array(config('mail.default'), [null, 'log', 'array'], true) && filled(config('mail.from.address'));
        }

        return isset(self::NEEDED[$channel]) && Platform::secret("carrier.$channel") !== null && array_filter(self::NEEDED[$channel], fn ($f) => blank(Platform::get("carrier.$channel")[$f] ?? null)) === [];
    }

    /** What an administrator may see of it. @return array<string, mixed> */
    public static function show(string $channel): array
    {
        return ['ready' => self::ready($channel), 'has_key' => Platform::secret("carrier.$channel") !== null] + (Platform::get("carrier.$channel") ?? []);
    }

    /** @param array<string, ?string> $data an empty key keeps the one there is */
    public static function save(string $channel, array $data): void
    {
        $data = array_map(fn ($v) => trim((string) $v), $data);
        $channel === 'sms' && filled($data['url'] ?? '') && ! str_starts_with($data['url'], 'https://') && throw new Refused('The address of the SMS company must start with https://', 'HTTPS');
        Platform::put("carrier.$channel", array_intersect_key($data, array_flip(self::FIELDS[$channel])));
        filled($data['key'] ?? '') && Platform::keep("carrier.$channel", $data['key']);
    }

    /** No answer can also mean that it went out, so it is not tried again by itself: twice is worse than a line somebody sees. @return array{0: 'sent'|'failed', 1: ?string} */
    public static function send(string $channel, string $to, string $text): array
    {
        if (! self::ready($channel)) {
            return ['failed', 'NOT_SET'];
        }
        try {
            $sent = match ($channel) {
                'sms' => self::sms($to, $text), 'whatsapp' => self::whatsapp($to, $text), default => self::mail($to, $text)
            };
        } catch (ConnectionException) {
            $sent = null;
        }

        return match ($sent) {
            true => ['sent', null], false => ['failed', 'REFUSED'], null => ['failed', 'SILENT']
        };
    }

    /** Every SMS company here takes a number, a text and a key at one address; only the names differ, so they are typed in. */
    private static function sms(string $to, string $text): ?bool
    {
        $a = Platform::get('carrier.sms');
        parse_str($a['fields'], $fields);
        array_walk_recursive($fields, function (&$v) use ($a, $to, $text) {
            $v = strtr((string) $v, ['{to}' => $to, '{text}' => $text, '{key}' => (string) Platform::secret('carrier.sms'), '{sender}' => $a['sender'] ?? '']);
        });
        $call = Http::timeout(15)->connectTimeout(5)->withoutRedirecting();
        $answer = strtoupper($a['method']) === 'GET' ? $call->get($a['url'], $fields) : $call->asForm()->post($a['url'], $fields);

        return $answer->serverError() ? null : $answer->successful() && (blank($a['ok'] ?? '') || str_contains($answer->body(), $a['ok']));
    }

    /** WhatsApp lets a business write first only with an approved template. Ours has one place, for the whole text. */
    private static function whatsapp(string $to, string $text): ?bool
    {
        $a = Platform::get('carrier.whatsapp');
        $line = trim((string) preg_replace(['/\s*\R\s*/u', '/\s{2,}/u'], [' · ', ' '], $text));
        $answer = Http::timeout(15)->connectTimeout(5)->withToken((string) Platform::secret('carrier.whatsapp'))->acceptJson()->post('https://graph.facebook.com/'.config('clinic.whatsapp_version').'/'.rawurlencode($a['phone_id']).'/messages', [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to, 'type' => 'template',
            'template' => ['name' => $a['template'], 'language' => ['code' => $a['language']], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $line]]]]]]);

        return $answer->serverError() ? null : $answer->successful() && filled($answer->json('messages.0.id'));
    }

    private static function mail(string $to, string $text): bool
    {
        Mail::raw($text, fn ($m) => $m->to($to)->subject(strtok($text, "\n") ?: ''));

        return true;
    }
}
