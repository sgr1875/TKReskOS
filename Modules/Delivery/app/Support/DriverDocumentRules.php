<?php

namespace Modules\Delivery\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Aadhaar, PAN and driving licence fields. Used by driver self sign-up and by staff when adding a driver,
 * so both paths accept and reject the same input.
 */
final class DriverDocumentRules
{
    public const NUMBER_FIELDS = ['aadhaar_number', 'pan_number', 'license_number'];

    public const IMAGE_FIELDS = ['aadhaar_image', 'pan_image', 'license_image'];

    /** True when the request carries any Aadhaar, PAN or licence field. */
    public static function sent(Request $request): bool
    {
        return collect(self::NUMBER_FIELDS)->contains(fn (string $f) => $request->filled($f))
            || collect(self::IMAGE_FIELDS)->contains(fn (string $f) => $request->hasFile($f));
    }

    /**
     * Normalise the typed numbers, then validate that all three numbers and all three photos are present and valid.
     *
     * @return array{numbers: array<string, string>, files: array<string, \Illuminate\Http\UploadedFile>}
     */
    public static function validate(Request $request): array
    {
        $request->merge([
            'aadhaar_number' => preg_replace('/\s+/', '', (string) $request->input('aadhaar_number')),
            'pan_number' => strtoupper(trim((string) $request->input('pan_number'))),
            'license_number' => strtoupper(preg_replace('/[\s-]+/', '', (string) $request->input('license_number'))),
        ]);

        $image = ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        $data = $request->validate([
            'aadhaar_number' => ['required', 'regex:/^[2-9]\d{11}$/'],
            'pan_number' => ['required', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/'],
            'license_number' => ['required', 'regex:/^[A-Z]{2}\d{2}[0-9A-Z]{9,11}$/'],
            'aadhaar_image' => $image,
            'pan_image' => $image,
            'license_image' => $image,
        ], [
            'aadhaar_number.regex' => 'Enter a valid 12-digit Aadhaar number.',
            'pan_number.regex' => 'Enter a valid PAN number, for example ABCDE1234F.',
            'license_number.regex' => 'Enter a valid driving licence number.',
            'aadhaar_image.max' => 'Each image must be 5 MB or smaller.',
            'pan_image.max' => 'Each image must be 5 MB or smaller.',
            'license_image.max' => 'Each image must be 5 MB or smaller.',
        ]);

        return [
            'numbers' => [
                'aadhaar_number' => $data['aadhaar_number'],
                'pan_number' => $data['pan_number'],
                'license_number' => $data['license_number'],
            ],
            'files' => collect(self::IMAGE_FIELDS)
                ->mapWithKeys(fn (string $f) => [$f => $request->file($f)])
                ->all(),
        ];
    }
}
