<?php

namespace App\Services;

use App\Models\Document;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quotes, invoices and receipts. Kept on the private disk and served only after a permission
 * check. Photos are redrawn, which drops their metadata (place, device, time).
 */
class Documents
{
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public function store(PurchaseRequest $request, User $user, UploadedFile $file, array $data): Document
    {
        [$bytes, $mime, $ext] = $this->clean($file);
        $path = 'documents/'.$request->id.'/'.Str::random(40).'.'.$ext;
        Storage::disk('local')->put($path, $bytes);

        $document = $request->documents()->create($data + [
            'user_id' => $user->id,
            'original_name' => mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 120).'.'.$ext,
            'path' => $path,
            'mime' => $mime,
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ]);
        Audit::log('document.added', $request, ['document' => $document->id, 'kind' => $document->kind, 'sha256' => $document->sha256]);

        return $document;
    }

    /** Other requests that already hold the same file: the same receipt claimed twice. */
    public function duplicates(Document $document)
    {
        return Document::where('sha256', $document->sha256)->where('purchase_request_id', '!=', $document->purchase_request_id)
            ->with('purchaseRequest')->get();
    }

    /** @return array{0: string, 1: string, 2: string} bytes, MIME type, extension */
    private function clean(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $mime = (string) mime_content_type($path);
        if ($mime === 'application/pdf') {
            return [(string) file_get_contents($path), $mime, 'pdf'];
        }
        $size = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? @getimagesize($path) : false;
        // A small file can unpack into a huge picture: refuse before decoding.
        if (! $size || $size[0] * $size[1] > 40_000_000) {
            throw ValidationException::withMessages(['file' => __('ui.documents.bad_file')]);
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            throw ValidationException::withMessages(['file' => __('ui.documents.bad_file')]);
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($path)['Orientation'] ?? 1] ?? 0;
            if ($turn) {
                $image = imagerotate($image, $turn, 0);
            }
        }
        ob_start();
        if ($mime === 'image/png') {
            imagesavealpha($image, true);
            imagepng($image);
            $ext = 'png';
        } elseif ($mime === 'image/webp') {
            imagewebp($image, null, 85);
            $ext = 'webp';
        } else {
            imagejpeg($image, null, 85);
            $ext = 'jpg';
        }

        return [(string) ob_get_clean(), $mime, $ext];
    }
}
