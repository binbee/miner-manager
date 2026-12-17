<?php

namespace App\Http\Requests;

use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAvatarRequest extends FormRequest
{
    public const MAX_KILOBYTES = 2048;

    public const MAX_DIMENSION = 4000;

    /**
     * Image types we accept, keyed by the IMAGETYPE_* constant getimagesize() reports,
     * with the MIME type finfo must agree on.
     *
     * @var array<int, string>
     */
    private const ALLOWED_TYPES = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
    ];

    /**
     * Get the validation rules that apply to the request.
     *
     * "mimes" and "dimensions" both inspect the file contents, never the client's filename or
     * Content-Type. The dimension cap is checked from the header before GD ever decodes the
     * pixels, which is what stops decompression bombs (a tiny file declaring a huge canvas).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'avatar' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png',
                'max:'.self::MAX_KILOBYTES,
                'dimensions:min_width=1,min_height=1,max_width='.self::MAX_DIMENSION.',max_height='.self::MAX_DIMENSION,
            ],
        ];
    }

    /**
     * Second, explicit content check: getimagesize() and finfo must both identify the bytes
     * as JPEG or PNG, and must agree with each other.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('avatar')) {
                    return;
                }

                if ($this->detectedImageType() === null) {
                    $validator->errors()->add('avatar', 'The avatar must be a real JPEG or PNG image.');
                }
            },
        ];
    }

    /**
     * Detect the image type from the uploaded bytes, ignoring the client filename and MIME type.
     *
     * @return int|null IMAGETYPE_JPEG, IMAGETYPE_PNG, or null if the contents are anything else
     */
    public function detectedImageType(): ?int
    {
        $file = $this->file('avatar');

        if ($file === null || ! $file->isValid()) {
            return null;
        }

        $path = $file->getRealPath();
        $imageInfo = @getimagesize($path);

        if ($imageInfo === false || ! isset(self::ALLOWED_TYPES[$imageInfo[2]])) {
            return null;
        }

        $finfoMimeType = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        return $finfoMimeType === self::ALLOWED_TYPES[$imageInfo[2]] ? $imageInfo[2] : null;
    }
}
