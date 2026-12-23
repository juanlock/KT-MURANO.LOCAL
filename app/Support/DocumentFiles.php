<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Where the Document Archive keeps its files and how it hands them out (2026-12-23).
 *
 * - Stored in public/files/company_{id}/documents/{Y}/{m}/, a PRIVATE folder (.htaccess: no direct URL), encrypted with
 *   FileVault when this machine has the key. Old rows (plain files, or the old images/documents path) keep working.
 * - Served only by the app: the logged-in screens get short-lived signed links (preview / thumbnails / iframe), downloads
 *   go through the API, and the public transfer pages through their token.
 */
final class DocumentFiles
{
    public const MODULE = 'documents';

    /** Never accepted, even though the folder is no longer web-reachable. */
    public const BLOCKED = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'phar',
        'cgi', 'pl', 'py', 'sh', 'bash', 'exe', 'com', 'bat', 'cmd', 'jsp', 'asp', 'aspx', 'htaccess', 'scr', 'msi', 'vbs', 'ps1',
    ];

    /** Columns shared by `documents` and `document_versions`. */
    public static function store(UploadedFile $file, int $companyId): array
    {
        $original = basename($file->getClientOriginalName());
        $extension = strtolower($file->getClientOriginalExtension());
        if (in_array($extension, self::BLOCKED, true)) {
            abort(422, __('Files of this type cannot be stored').': .'.$extension);
        }
        $size = (int) $file->getSize();
        $mime = $file->getClientMimeType();

        $rel = CompanyFiles::dir($companyId, self::MODULE, true).'/'.date('Y/m');
        if (! is_dir(public_path($rel))) {
            mkdir(public_path($rel), 0755, true);
        }
        $safe = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'file';
        $name = time().'_'.Str::random(10).'_'.$safe.($extension ? '.'.$extension : '');
        $encrypted = FileVault::enabled();
        if ($encrypted) {
            $name .= '.enc';
            FileVault::encryptFile($file->getRealPath(), public_path($rel.'/'.$name));
        } else {
            $file->move(public_path($rel), $name);
        }

        return [
            'file_name' => $original,
            'file_path' => $rel.'/'.$name,
            'mime_type' => $mime,
            'extension' => $extension,
            'size' => $size,
            'encrypted' => $encrypted ? 1 : 0,
        ];
    }

    /** Short-lived link for the screens (img / iframe / fetch); the signature is the permission. */
    public static function signedUrl(string $type, int $id, int $minutes = 120): string
    {
        return URL::temporarySignedRoute('documents.file', now()->addMinutes($minutes), ['type' => $type, 'id' => $id], false);
    }

    /** Streams a stored file, decrypting it when it is encrypted. */
    public static function response(?string $relPath, string $name, ?string $mime, bool $inline = false, ?callable $after = null)
    {
        $abs = $relPath ? public_path($relPath) : null;
        if (! $abs || ! is_file($abs)) {
            abort(404, __('File not found'));
        }
        $disposition = HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, Str::ascii($name) ?: 'file');
        $headers = [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'Content-Length' => (string) FileVault::plainSize($abs),
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];
        // An inline HTML / SVG / XML from a stranger must not run as a page of this site (not for PDFs: a sandbox breaks
        // the browser's PDF viewer).
        if ($inline && preg_match('/html|svg|xml|javascript/i', (string) $mime.' '.$name)) {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox";
        }

        return response()->stream(function () use ($abs, $after) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            FileVault::decryptTo($abs, function ($bytes) {
                echo $bytes;
                flush();
            });
            if ($after) {
                $after();
            }
        }, 200, $headers);
    }
}
