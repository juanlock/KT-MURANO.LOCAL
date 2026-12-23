<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\DocumentShareItem;
use App\Models\DocumentVersion;
use App\Services\DocumentTransfers as T;
use App\Support\DocumentFiles;
use App\Support\FileVault;
use App\Support\ModuleFlags;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Document Archive -> Transfers, the public side (2026-12-23). No login: the 48-character token in the link is the
 * access, plus what the sender asked for -- a password and / or a code sent to one of the recipients' emails.
 *
 *  GET  /transfer/{token}                 the page (password -> email code -> files / upload form)
 *  POST /transfer/{token}/password        POST /transfer/{token}/email      POST /transfer/{token}/code
 *  GET  /transfer/{token}/file/{item}     one file        GET /transfer/{token}/zip     all files in one zip
 *  POST /transfer/{token}/upload          files for a request
 *
 * What a visitor already passed is kept in their session (per share). Every step is written to document_share_events.
 */
class DocumentTransferController extends Controller
{
    private const MAX_UPLOAD_KB = 51200;

    private function share(string $token): DocumentShare
    {
        $s = DocumentShare::withoutGlobalScopes()->whereNull('deleted_at')->where('token', $token)->firstOrFail();
        abort_unless(ModuleFlags::enabled((int) $s->company_id, 'documents'), 404);

        return $s;
    }

    private function key(DocumentShare $s): string
    {
        return 'transfer_'.$s->id;
    }

    private function state(Request $r, DocumentShare $s): array
    {
        return (array) $r->session()->get($this->key($s), []);
    }

    private function put(Request $r, DocumentShare $s, array $data): void
    {
        $r->session()->put($this->key($s), array_merge($this->state($r, $s), $data));
    }

    /** What the visitor still has to do: password | email | code | null (in). */
    private function step(Request $r, DocumentShare $s): ?string
    {
        $st = $this->state($r, $s);
        if ($s->password_hash && empty($st['password'])) {
            return 'password';
        }
        if ($s->require_verification && empty($st['verified'])) {
            return empty($st['email']) ? 'email' : 'code';
        }

        return null;
    }

    private function view(Request $r, DocumentShare $s, array $extra = [])
    {
        $lang = $s->lang;
        app()->setLocale($lang === 'en' ? 'en' : 'es');
        $status = $s->status();
        $step = $status === 'active' || ($status === 'used_up' && $s->kind === 'send') ? $this->step($r, $s) : null;
        $st = $this->state($r, $s);
        $items = [];
        if ($status === 'active' && ! $step && $s->kind === 'send') {
            $items = DocumentShareItem::where('share_id', $s->id)->get()->map(function ($it) {
                $d = Document::withoutGlobalScopes()->whereNull('deleted_at')->find($it->document_id);

                return $d ? ['id' => $it->id, 'title' => $d->title, 'file_name' => $d->file_name, 'size' => (int) $d->size, 'ext' => $d->extension] : null;
            })->filter()->values()->all();
        }
        if (! $step && $status === 'active' && empty($st['opened'])) {
            T::event($s, 'opened', ['email' => $st['email'] ?? null]);
            $this->put($r, $s, ['opened' => 1]);
        }

        return response()->view('transfer.show', array_merge([
            'share' => $s, 'status' => $status, 'step' => $step, 'items' => $items, 'lang' => $lang,
            't' => fn ($en, $es) => T::t($lang, $en, $es),
            'brand' => T::brand((int) $s->company_id), 'email' => $st['email'] ?? null,
            'maxMb' => (int) (self::MAX_UPLOAD_KB / 1024), 'encrypted' => FileVault::enabled(),
        ], $extra))->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request, string $token)
    {
        $s = $this->share($token);
        if ($s->status() === 'expired' && ! $request->session()->get('transfer_expired_'.$s->id)) {
            T::event($s, 'expired_visit');
            $request->session()->put('transfer_expired_'.$s->id, 1);
        }

        return $this->view($request, $s);
    }

    public function password(Request $request, string $token)
    {
        $s = $this->share($token);
        abort_unless($s->status() === 'active' && $s->password_hash, 404);
        if (Hash::check((string) $request->input('password'), $s->password_hash)) {
            $this->put($request, $s, ['password' => 1]);
            T::event($s, 'password_ok');

            return redirect('/transfer/'.$token);
        }
        T::event($s, 'password_failed');

        return redirect('/transfer/'.$token)->withErrors(['password' => T::t($s->lang, 'Wrong password.', 'Contraseña incorrecta.')]);
    }

    public function email(Request $request, string $token)
    {
        $s = $this->share($token);
        abort_unless($s->status() === 'active' && $s->require_verification && $this->step($request, $s) !== 'password', 404);
        $email = strtolower(trim((string) $request->input('email')));
        $allowed = $s->recipientList();
        // The same answer whether or not the address is on the list: the page must not tell a stranger who the recipients are.
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && in_array($email, $allowed, true)) {
            T::issueCode($s, $email);
            T::event($s, 'code_sent', ['email' => $email]);
        } else {
            T::event($s, 'code_refused', ['email' => Str::limit($email, 180, '')]);
        }
        $this->put($request, $s, ['email' => $email]);

        return redirect('/transfer/'.$token)->with('transfer_notice', T::t($s->lang,
            'If that address is one of the recipients, a 6-digit code is on its way.', 'Si ese correo es uno de los destinatarios, te llega un código de 6 dígitos.'));
    }

    public function code(Request $request, string $token)
    {
        $s = $this->share($token);
        $st = $this->state($request, $s);
        abort_unless($s->status() === 'active' && $s->require_verification && ! empty($st['email']), 404);
        if ($request->boolean('restart')) {
            $this->put($request, $s, ['email' => null]);

            return redirect('/transfer/'.$token);
        }
        $ok = T::checkCode($s, $st['email'], (string) $request->input('code'));
        if ($ok === true) {
            $this->put($request, $s, ['verified' => 1]);
            T::event($s, 'verified', ['email' => $st['email']]);

            return redirect('/transfer/'.$token);
        }
        T::event($s, 'code_failed', ['email' => $st['email'], 'detail' => $ok]);
        $msg = $ok === 'locked' ? T::t($s->lang, 'Too many attempts: ask for a new code.', 'Demasiados intentos: pide un código nuevo.')
            : ($ok === 'expired' ? T::t($s->lang, 'The code expired: ask for a new one.', 'El código venció: pide uno nuevo.')
                : T::t($s->lang, 'Wrong code.', 'Código incorrecto.'));

        return redirect('/transfer/'.$token)->withErrors(['code' => $msg]);
    }

    /** The visitor passed every check and the link is usable for $kind. */
    private function gate(Request $request, DocumentShare $s, string $kind): void
    {
        abort_unless($s->kind === $kind && $s->status() === 'active' && $this->step($request, $s) === null, 403);
    }

    private function counted(Request $request, DocumentShare $s, string $what): void
    {
        $st = $this->state($request, $s);
        if (empty($st['notified_'.$what])) {
            $who = $st['email'] ?? $request->ip();
            T::notifyOwner($s, $what === 'download'
                ? T::t($s->lang, "$who downloaded files of this send.", "$who descargó archivos de este envío.")
                : T::t($s->lang, "$who uploaded files for this request.", "$who subió archivos a esta solicitud."));
            $this->put($request, $s, ['notified_'.$what => 1]);
        }
    }

    public function file(Request $request, string $token, int $item)
    {
        $s = $this->share($token);
        $this->gate($request, $s, 'send');
        $it = DocumentShareItem::where('share_id', $s->id)->findOrFail($item);
        $d = Document::withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $s->company_id)->findOrFail($it->document_id);
        // Counted before the bytes go out: a cap of 1 must not let two parallel clicks through.
        $n = DB::table('document_shares')->where('id', $s->id)
            ->where(fn ($q) => $q->whereNull('max_downloads')->orWhereColumn('download_count', '<', 'max_downloads'))
            ->increment('download_count');
        abort_unless($n, 403);
        $it->increment('download_count');
        T::event($s, 'downloaded', ['email' => $this->state($request, $s)['email'] ?? null, 'document_id' => $d->id]);
        $this->counted($request, $s, 'download');

        return DocumentFiles::response($d->file_path, $d->file_name, $d->mime_type, $request->boolean('inline'));
    }

    public function zip(Request $request, string $token)
    {
        $s = $this->share($token);
        $this->gate($request, $s, 'send');
        $docs = Document::withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $s->company_id)
            ->whereIn('id', DocumentShareItem::where('share_id', $s->id)->pluck('document_id'))->get();
        abort_if($docs->isEmpty(), 404);
        $n = DB::table('document_shares')->where('id', $s->id)
            ->where(fn ($q) => $q->whereNull('max_downloads')->orWhereColumn('download_count', '<', 'max_downloads'))
            ->increment('download_count');
        abort_unless($n, 403);

        $tmpDir = storage_path('app/transfer_tmp/'.Str::random(16));
        mkdir($tmpDir, 0700, true);
        $zipPath = $tmpDir.'/files.zip';
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE);
        $used = [];
        foreach ($docs as $d) {
            $abs = public_path($d->file_path);
            if (! is_file($abs)) {
                continue;
            }
            $plain = $tmpDir.'/'.$d->id;
            FileVault::decryptToFile($abs, $plain);
            $name = $d->file_name ?: ('file-'.$d->id);
            $base = $name;
            for ($i = 2; isset($used[strtolower($name)]); $i++) {
                $name = pathinfo($base, PATHINFO_FILENAME).' ('.$i.')'.(pathinfo($base, PATHINFO_EXTENSION) ? '.'.pathinfo($base, PATHINFO_EXTENSION) : '');
            }
            $used[strtolower($name)] = true;
            $zip->addFile($plain, $name);
        }
        $zip->close();
        // The decrypted copies never stay on disk; the zip goes after it is sent, then its folder.
        foreach ($docs as $d) {
            @unlink($tmpDir.'/'.$d->id);
        }
        app()->terminating(function () use ($tmpDir) {
            @unlink($tmpDir.'/files.zip');
            @rmdir($tmpDir);
        });
        T::event($s, 'downloaded_zip', ['email' => $this->state($request, $s)['email'] ?? null, 'detail' => $docs->count().' file(s)']);
        $this->counted($request, $s, 'download');

        $res = response()->download($zipPath, (Str::slug($s->title) ?: 'files').'.zip')->deleteFileAfterSend(true);
        $res->headers->set('Cache-Control', 'private, no-store');

        return $res;
    }

    public function upload(Request $request, string $token)
    {
        $s = $this->share($token);
        $this->gate($request, $s, 'request');
        $st = $this->state($request, $s);
        $request->validate([
            'files' => 'required|array|min:1|max:20',
            'files.*' => 'file|max:'.self::MAX_UPLOAD_KB,
            'name' => 'nullable|string|max:120',
            'email' => (empty($st['email']) ? 'required' : 'nullable').'|email|max:191',
            'note' => 'nullable|string|max:2000',
            'website' => 'nullable|max:0',                                      // honeypot
        ]);
        $files = $request->file('files');
        if ($s->max_files && $s->upload_count + count($files) > $s->max_files) {
            return back()->withErrors(['files' => T::t($s->lang, 'This request accepts '.($s->max_files - $s->upload_count).' more file(s).',
                'Esta solicitud acepta '.max(0, $s->max_files - $s->upload_count).' archivo(s) más.')]);
        }
        // A blocked type (.php, .exe...) is refused on the form, before any file of the batch is stored.
        foreach ($files as $file) {
            $ext = strtolower($file->getClientOriginalExtension());
            if (in_array($ext, DocumentFiles::BLOCKED, true)) {
                return back()->withErrors(['files' => T::t($s->lang, 'Files of this type cannot be uploaded: ', 'No se pueden subir archivos de este tipo: ')
                    .$file->getClientOriginalName()]);
            }
        }
        $email = $st['email'] ?? strtolower((string) $request->email);
        $name = trim((string) $request->name);
        $who = trim($name.' <'.$email.'>');
        $count = 0;
        foreach ($files as $file) {
            $stored = DocumentFiles::store($file, (int) $s->company_id);
            $doc = new Document();
            $doc->forceFill([
                'company_id' => $s->company_id,
                'folder_id' => $s->folder_id,
                'title' => pathinfo($stored['file_name'], PATHINFO_FILENAME),
                'description' => T::t($s->lang, 'Received through the request "', 'Recibido por la solicitud «').$s->title
                    .T::t($s->lang, '" from ', '» de ').$who.($request->note ? "\n".$request->note : ''),
                'reference' => 'Transfer #'.$s->id,
                'version' => 1,
                'uploaded_by' => null,
            ] + $stored)->save();
            $v = new DocumentVersion();
            $v->forceFill($stored + ['company_id' => $s->company_id, 'document_id' => $doc->id, 'version' => 1,
                'note' => 'Transfer #'.$s->id.' '.$who])->save();
            T::event($s, 'uploaded', ['email' => $email, 'name' => $name, 'document_id' => $doc->id, 'detail' => $stored['file_name']]);
            $count++;
        }
        DB::table('document_shares')->where('id', $s->id)->increment('upload_count', $count);
        $this->counted($request, $s, 'upload');

        return redirect('/transfer/'.$token)->with('transfer_notice', T::t($s->lang, "$count file(s) received. Thank you.", "$count archivo(s) recibidos. Gracias."));
    }
}
