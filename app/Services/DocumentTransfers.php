<?php

namespace App\Services;

use App\Models\DocumentShare;
use App\Support\CompanyMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Document Archive -> Transfers (2026-12-23, Hexiosec Transfer as the model): shared pieces of the screens' API
 * (DocumentShareController) and the public pages (DocumentTransferController).
 * Emails go out through the company's own mail server (CompanyMail); a dev PC never reaches real people (DevMailGuard).
 */
final class DocumentTransfers
{
    public static function t(?string $lang, string $en, string $es): string
    {
        return $lang === 'en' ? $en : $es;
    }

    public static function link(DocumentShare $share): string
    {
        return url('/transfer/'.$share->token);
    }

    public static function newToken(): string
    {
        do {
            $token = Str::random(48);
        } while (DB::table('document_shares')->where('token', $token)->exists());

        return $token;
    }

    /** Company name + logo for the public pages and the emails. */
    public static function brand(int $companyId): array
    {
        $co = DB::table('companies')->where('id', $companyId)->first(['name', 'logo']);
        $logo = DB::table('settings')->where('company_id', $companyId)->value('logo') ?: ($co->logo ?? null);
        $url = null;
        if ($logo && ! str_contains($logo, 'logo-default')) {
            $url = Str::startsWith($logo, ['http://', 'https://']) ? $logo
                : (Str::startsWith($logo, ['files/', 'images/', '/']) ? asset(ltrim($logo, '/')) : asset('images/'.$logo));
        }

        return ['name' => $co->name ?? 'Murano', 'logo' => $url];
    }

    /** The company's rules: longest link life (days) and the only recipient domains allowed (empty = any). */
    public static function rules(int $companyId): array
    {
        $row = DB::table('settings')->where('company_id', $companyId)->whereNull('deleted_at')->first(['doc_share_max_days', 'doc_share_domains']);
        $domains = collect(preg_split('/[\s,;]+/', strtolower((string) ($row->doc_share_domains ?? ''))))
            ->map(fn ($d) => ltrim(trim($d), '@'))->filter()->unique()->values()->all();

        return ['max_days' => max(1, min(365, (int) ($row->doc_share_max_days ?? 30) ?: 30)), 'domains' => $domains];
    }

    /** Emails outside the allowed domains (empty array = all fine). */
    public static function blockedEmails(int $companyId, array $emails): array
    {
        $domains = self::rules($companyId)['domains'];
        if (! $domains) {
            return [];
        }

        return array_values(array_filter($emails, function ($e) use ($domains) {
            $d = strtolower((string) Str::after($e, '@'));
            foreach ($domains as $ok) {
                if ($d === $ok || str_ends_with($d, '.'.$ok)) {
                    return false;
                }
            }

            return true;
        }));
    }

    public static function normaliseEmails($raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\s,;]+/', $raw);
        }

        return collect((array) $raw)->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values()->all();
    }

    public static function event(DocumentShare $share, string $event, array $data = []): void
    {
        $req = request();
        DB::table('document_share_events')->insert([
            'company_id' => $share->company_id,
            'share_id' => $share->id,
            'event' => $event,
            'email' => $data['email'] ?? null,
            'name' => isset($data['name']) ? Str::limit((string) $data['name'], 180, '') : null,
            'document_id' => $data['document_id'] ?? null,
            'detail' => isset($data['detail']) ? Str::limit((string) $data['detail'], 250, '') : null,
            'ip' => $req ? $req->ip() : null,
            'user_agent' => $req ? Str::limit((string) $req->userAgent(), 250, '') : null,
            'user_id' => $data['user_id'] ?? null,
            'created_at' => now(),
        ]);
        if (! in_array($event, ['created', 'email_sent', 'revoked', 'extended'], true)) {
            DB::table('document_shares')->where('id', $share->id)->update(['last_activity_at' => now()]);
        }
    }

    // ---------------------------------------------------------------- emails

    private static function send(int $companyId, string $to, string $subject, string $html): bool
    {
        try {
            [$mailer, $from, $fromName] = CompanyMail::mailer($companyId);
            $mailer->html($html, function ($m) use ($to, $subject, $from, $fromName) {
                if ($from) {
                    $m->from($from, $fromName);
                }
                $m->to($to)->subject($subject);
            });

            return true;
        } catch (\Throwable $e) {
            Log::warning('Document transfer mail to '.$to.' failed: '.$e->getMessage());

            return false;
        }
    }

    private static function layout(array $brand, string $body): string
    {
        $logo = $brand['logo'] ? '<img src="'.e($brand['logo']).'" alt="" style="max-height:40px;max-width:180px">'
            : '<strong style="font-size:17px">'.e($brand['name']).'</strong>';

        return '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:15px;color:#1f2937;max-width:560px;margin:0 auto;padding:16px">'
            .'<div style="margin-bottom:16px">'.$logo.'</div>'.$body
            .'<p style="color:#6b7280;font-size:12.5px;margin-top:24px">'.e($brand['name']).'</p></div>';
    }

    private static function button(string $url, string $label): string
    {
        return '<p style="margin:20px 0"><a href="'.e($url).'" style="background:#2563eb;color:#fff;padding:11px 20px;border-radius:8px;'
            .'text-decoration:none;font-weight:600;display:inline-block">'.e($label).'</a></p>';
    }

    /** The link to every recipient. Returns how many emails went out. */
    public static function mailRecipients(DocumentShare $share, ?string $senderName = null): int
    {
        $lang = $share->lang;
        $brand = self::brand((int) $share->company_id);
        $sender = $senderName ?: $brand['name'];
        $isSend = $share->kind === 'send';
        $files = $isSend ? $share->items()->count() : 0;
        $subject = $isSend
            ? self::t($lang, "$sender sent you files: ", "$sender te envió archivos: ").$share->title
            : self::t($lang, "$sender is requesting files: ", "$sender te pide archivos: ").$share->title;
        $body = '<h2 style="font-size:19px;margin:0 0 8px">'.e($share->title).'</h2>'
            .($isSend
                ? '<p>'.e(self::t($lang, "$sender shared $files file(s) with you through a secure link.", "$sender compartió contigo $files archivo(s) por un enlace seguro.")).'</p>'
                : '<p>'.e(self::t($lang, "$sender asks you to upload files through a secure link.", "$sender te pide que subas archivos por un enlace seguro.")).'</p>')
            .($share->message ? '<p style="background:#f3f4f6;border-radius:8px;padding:10px 12px;white-space:pre-line">'.e($share->message).'</p>' : '')
            .self::button(self::link($share), $isSend ? self::t($lang, 'Open the files', 'Abrir los archivos') : self::t($lang, 'Upload files', 'Subir archivos'))
            .'<p style="color:#6b7280;font-size:13px">'.e(self::t($lang, 'The link expires on ', 'El enlace vence el ')
                .$share->expires_at->format('d-m-Y H:i')).'.'
            .($share->password_hash ? ' '.e(self::t($lang, 'It is protected with a password that the sender gives you separately.', 'Está protegido con una contraseña que el remitente te da por separado.')) : '')
            .($share->require_verification ? ' '.e(self::t($lang, 'You will be asked for a code sent to this email.', 'Se te pedirá un código enviado a este correo.')) : '')
            .'</p>';
        $n = 0;
        foreach ($share->recipientList() as $to) {
            if (self::send((int) $share->company_id, $to, $subject, self::layout($brand, $body))) {
                self::event($share, 'email_sent', ['email' => $to]);
                $n++;
            }
        }

        return $n;
    }

    public static function mailCode(DocumentShare $share, string $email, string $code): bool
    {
        $lang = $share->lang;
        $brand = self::brand((int) $share->company_id);
        $body = '<p>'.e(self::t($lang, 'Your access code for', 'Tu código de acceso para')).' <strong>'.e($share->title).'</strong>:</p>'
            .'<p style="font-size:28px;font-weight:700;letter-spacing:6px;margin:14px 0">'.e($code).'</p>'
            .'<p style="color:#6b7280;font-size:13px">'.e(self::t($lang, 'It is valid for 10 minutes. If you did not ask for it, ignore this email.',
                'Vale por 10 minutos. Si no lo pediste, ignora este correo.')).'</p>';

        return self::send((int) $share->company_id, $email, self::t($lang, 'Access code: ', 'Código de acceso: ').$code, self::layout($brand, $body));
    }

    /** Tells the person who made the transfer (once per visitor and kind of action; the page decides when). */
    public static function notifyOwner(DocumentShare $share, string $what): void
    {
        if (! $share->notify_owner || ! $share->created_by) {
            return;
        }
        $user = DB::table('users')->where('id', $share->created_by)->first(['email', 'username']);
        if (! $user || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $lang = $share->lang;
        $brand = self::brand((int) $share->company_id);
        $body = '<p><strong>'.e($share->title).'</strong></p><p>'.e($what).'</p>'
            .'<p style="color:#6b7280;font-size:13px">'.e(self::t($lang, 'Details: Document Archive -> Transfers.', 'Detalle: Archivo de documentos -> Envíos y solicitudes.')).'</p>';
        self::send((int) $share->company_id, $user->email, self::t($lang, 'Transfer: ', 'Envío: ').$share->title, self::layout($brand, $body));
    }

    // ---------------------------------------------------------------- codes

    public static function issueCode(DocumentShare $share, string $email): bool
    {
        $code = (string) random_int(100000, 999999);
        DB::table('document_share_codes')->where('share_id', $share->id)->where('email', $email)->whereNull('verified_at')->delete();
        DB::table('document_share_codes')->insert([
            'share_id' => $share->id, 'email' => $email, 'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return self::mailCode($share, $email, $code);
    }

    /** true = right code; string = why not. */
    public static function checkCode(DocumentShare $share, string $email, string $code)
    {
        $row = DB::table('document_share_codes')->where('share_id', $share->id)->where('email', $email)
            ->whereNull('verified_at')->orderByDesc('id')->first();
        if (! $row || now()->greaterThan($row->expires_at)) {
            return 'expired';
        }
        if ($row->attempts >= 5) {
            return 'locked';
        }
        if (! Hash::check(trim($code), $row->code_hash)) {
            DB::table('document_share_codes')->where('id', $row->id)->increment('attempts');

            return 'wrong';
        }
        DB::table('document_share_codes')->where('id', $row->id)->update(['verified_at' => now(), 'updated_at' => now()]);

        return true;
    }
}
