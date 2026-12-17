<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAvatarRequest;
use GdImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AvatarController extends Controller
{
    /**
     * Private disk (storage/app/private). Nothing here is reachable through public/.
     */
    private const DISK = 'local';

    private const DIRECTORY = 'avatars';

    /**
     * Avatars are shown small, so the re-encoded copy is downscaled to fit this box.
     */
    private const OUTPUT_MAX_DIMENSION = 512;

    private const JPEG_QUALITY = 85;

    /**
     * Validate, sanitise and store a new avatar for the logged-in user.
     */
    public function update(UpdateAvatarRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Type comes from the file contents (checked again in the request), never from the
        // client's filename or Content-Type header.
        $imageType = $request->detectedImageType();
        $jpegBytes = $imageType === null
            ? null
            : $this->reencodeAsJpeg($request->file('avatar')->getRealPath(), $imageType);

        if ($jpegBytes === null) {
            throw ValidationException::withMessages([
                'avatar' => 'The avatar could not be read as an image. Please upload a valid JPEG or PNG.',
            ]);
        }

        // Our own random name and our own extension; the original filename is never used.
        $newPath = self::DIRECTORY.'/'.Str::uuid().'.jpg';
        $disk = Storage::disk(self::DISK);

        if (! $disk->put($newPath, $jpegBytes)) {
            throw ValidationException::withMessages(['avatar' => 'The avatar could not be saved. Please try again.']);
        }

        $oldPath = $user->avatar_path;

        try {
            // forceFill: avatar_path is deliberately not mass-assignable.
            $user->forceFill(['avatar_path' => $newPath])->save();
        } catch (Throwable $exception) {
            $disk->delete($newPath);

            throw $exception;
        }

        if ($oldPath !== null && $this->isAvatarPath($oldPath)) {
            $disk->delete($oldPath);
        }

        return Redirect::route('profile.edit')->with('status', 'avatar-updated');
    }

    /**
     * Stream the logged-in user's own avatar. The path comes only from their own record.
     */
    public function show(Request $request): StreamedResponse
    {
        $path = $request->user()->avatar_path;
        $disk = Storage::disk(self::DISK);

        abort_if($path === null || ! $this->isAvatarPath($path) || ! $disk->exists($path), 404);

        $stream = $disk->readStream($path);

        abort_if($stream === null, 404);

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            // Fixed type: we only ever store JPEGs we encoded ourselves.
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Length' => (string) $disk->size($path),
            'Content-Disposition' => 'inline; filename="avatar.jpg"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Decode the upload with GD and encode a brand-new JPEG from its pixels.
     *
     * WHY THIS NEUTRALISES A PHP FILE RENAMED TO .jpg (OR A JPEG/PHP POLYGLOT):
     * - A plain PHP script renamed to "shell.jpg" contains no image data. getimagesize()
     *   and finfo already reject it, and if anything slipped through, GD's decoder would
     *   fail here and the upload is rejected with nothing stored.
     * - A polyglot is a real, decodable image with PHP code (or other payload) hidden in
     *   bytes the decoder ignores: EXIF/comment segments, PNG text chunks, or data appended
     *   after the end-of-image marker. If we stored the uploaded bytes, that payload would
     *   sit on disk intact.
     * - GD reads only the pixel values into memory. We then copy those pixels onto a new,
     *   empty canvas and ask GD to write a fresh JPEG. The output is generated from pixel
     *   data alone: no original header, metadata, comment or trailing bytes survive, so
     *   the payload (and any EXIF data such as GPS location) is gone.
     * - JPEG is lossy, so the compressed bytes are recomputed rather than copied. Even
     *   payloads hidden in pixel values do not come through byte-for-byte.
     * - The file is then stored under a random name with a .jpg extension we choose, on
     *   a private disk, and always served as image/jpeg with nosniff. So nothing would
     *   execute or render it as PHP or HTML even if bytes survived.
     *
     * @param  int  $imageType  IMAGETYPE_JPEG or IMAGETYPE_PNG, detected from the file contents
     * @return string|null The new JPEG bytes, or null if the image could not be decoded
     */
    private function reencodeAsJpeg(string $sourcePath, int $imageType): ?string
    {
        try {
            // Decode with the decoder for the type WE detected, not the one the client claimed.
            // "@" plus the false check: corrupt data makes GD warn and return false.
            $source = match ($imageType) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
                IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
                default => false,
            };

            if (! $source instanceof GdImage) {
                return null;
            }

            $sourceWidth = imagesx($source);
            $sourceHeight = imagesy($source);

            if ($sourceWidth < 1 || $sourceHeight < 1) {
                return null;
            }

            $scale = min(1, self::OUTPUT_MAX_DIMENSION / max($sourceWidth, $sourceHeight));
            $targetWidth = max(1, (int) round($sourceWidth * $scale));
            $targetHeight = max(1, (int) round($sourceHeight * $scale));

            // A brand-new canvas: none of the uploaded file's bytes are carried over, only the
            // pixels copied below. White background, because JPEG has no transparency.
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

            if ($canvas === false) {
                return null;
            }

            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
            unset($source);

            // Encode a fresh JPEG from the canvas pixels. GD writes no EXIF, comments or
            // trailing data, so this output contains nothing from the original upload.
            $bufferLevel = ob_get_level();
            ob_start();

            try {
                $encoded = imagejpeg($canvas, null, self::JPEG_QUALITY);
            } finally {
                $jpegBytes = ob_get_level() > $bufferLevel ? ob_get_clean() : false;
            }

            return $encoded && is_string($jpegBytes) && $jpegBytes !== '' ? $jpegBytes : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Only ever read or delete files inside our own avatars directory.
     */
    private function isAvatarPath(string $path): bool
    {
        return preg_match('#^'.self::DIRECTORY.'/[0-9a-f-]{36}\.jpg$#D', $path) === 1;
    }
}
