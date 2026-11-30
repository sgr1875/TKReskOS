<?php

namespace Modules\Inventory\Services\Recipe;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Media;
use Symfony\Component\Process\Process;

/**
 * Reads a recipe card photo with Tesseract OCR and turns it into suggested
 * ingredient lines. Nothing is saved here; the admin reviews the suggestions
 * on the card and saves through the normal draft flow.
 */
class RecipeImageConverter
{
    private const UNIT_ALIASES = [
        'g' => 'g', 'gm' => 'g', 'gms' => 'g', 'gram' => 'g', 'grams' => 'g',
        'kg' => 'kg', 'kgs' => 'kg', 'kilo' => 'kg',
        'ml' => 'ml', 'l' => 'l', 'ltr' => 'l', 'litre' => 'l', 'liter' => 'l',
        'tsp' => 'tsp', 'tbsp' => 'tbsp', 'cup' => 'cup', 'cups' => 'cup',
        'nos' => 'nos', 'no' => 'nos', 'pcs' => 'pcs', 'pc' => 'pcs',
    ];

    public function convert(int $mediaId): array
    {
        $media = Media::query()->find($mediaId);
        if (! $media || ! $media->isImage()) {
            throw new DomainException('Upload a JPG, PNG or WebP image first.');
        }

        $text = $this->ocr($media);
        $ingredients = $this->ingredientIndex();
        $preps = $this->prepIndex();

        $lines = [];
        $unmatched = [];
        $method = [];

        foreach (preg_split('/\R/', $text) ?: [] as $raw) {
            $line = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
            if ($line === '') {
                continue;
            }

            [$qty, $unit, $rest] = $this->parseQuantity($line);
            $match = $this->matchName($rest ?? $line, $ingredients, $preps);

            if ($match !== null && $qty !== null) {
                $lines[] = [
                    'choice' => $match['choice'],
                    'label' => $match['label'],
                    'quantity' => $qty,
                    'unit' => $unit ?? $match['unit'],
                    'loss_pct' => 0,
                    'source' => $line,
                ];
            } elseif ($qty !== null) {
                $unmatched[] = $line;
            } else {
                $method[] = $line;
            }
        }

        return [
            'lines' => $lines,
            'unmatched' => $unmatched,
            'method' => implode("\n", $method),
            'raw_text' => $text,
        ];
    }

    private function ocr(Media $media): string
    {
        $bin = (string) env('TESSERACT_BIN', 'C:/Program Files/Tesseract-OCR/tesseract.exe');
        if (! is_file($bin)) {
            throw new DomainException('Tesseract is not installed on this server.');
        }

        $ext = strtolower(pathinfo((string) $media->getRawOriginal('path'), PATHINFO_EXTENSION)) ?: 'jpg';
        $tmp = tempnam(sys_get_temp_dir(), 'recipe-ocr').'.'.$ext;
        file_put_contents($tmp, (string) $media->getContent());

        try {
            $process = new Process([$bin, $tmp, 'stdout', '-l', 'eng', '--psm', '6']);
            $process->setTimeout(60);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new DomainException('Could not read the image. Try a clearer, straight-on photo.');
            }

            return $process->getOutput();
        } finally {
            @unlink($tmp);
        }
    }

    /** @return array{0: ?float, 1: ?string, 2: string} quantity, unit, remaining text */
    private function parseQuantity(string $line): array
    {
        // "2 kg Rice", "500g Urad dal", "1 tsp - salt", "3 Curry leaves"
        if (preg_match('/^(\d+(?:\.\d+)?)\s*([a-zA-Z]+)?\.?\s*[-:]?\s*(.*)$/u', $line, $m)) {
            $unitWord = isset($m[2]) ? strtolower($m[2]) : null;
            $unit = $unitWord !== null ? (self::UNIT_ALIASES[$unitWord] ?? null) : null;
            $rest = $unit !== null ? $m[3] : trim(($unitWord ?? '').' '.$m[3]);

            return [(float) $m[1], $unit, trim($rest)];
        }

        return [null, null, $line];
    }

    /** @return ?array{choice: string, label: string, unit: ?string} */
    private function matchName(string $text, array $ingredients, array $preps): ?array
    {
        $haystack = mb_strtolower($text);
        $best = null;
        $bestLen = 0;

        foreach ($ingredients as $i) {
            if ($i['key'] !== '' && str_contains($haystack, $i['key']) && strlen($i['key']) > $bestLen) {
                $best = ['choice' => 'ing:'.$i['id'], 'label' => $i['name'], 'unit' => $i['unit']];
                $bestLen = strlen($i['key']);
            }
        }
        foreach ($preps as $p) {
            if ($p['key'] !== '' && str_contains($haystack, $p['key']) && strlen($p['key']) > $bestLen) {
                $best = ['choice' => 'prep:'.$p['recipe_key'], 'label' => $p['name'], 'unit' => $p['unit']];
                $bestLen = strlen($p['key']);
            }
        }

        return $best;
    }

    private function ingredientIndex(): array
    {
        return DB::table('ingredients as i')->join('units as u', 'u.id', '=', 'i.unit_id')
            ->whereNull('i.deleted_at')
            ->get(['i.id', 'i.name', 'u.symbol'])
            ->map(function ($r) {
                $name = $this->en($r->name);

                return ['id' => $r->id, 'name' => $name, 'key' => mb_strtolower($name), 'unit' => $this->en($r->symbol)];
            })->all();
    }

    private function prepIndex(): array
    {
        return DB::table('recipes')->where('kind', 'prep')->where('status', 'published')
            ->orderByDesc('version')->get()->unique('recipe_key')->values()
            ->map(function ($r) {
                $name = $this->en($r->name);

                return ['recipe_key' => $r->recipe_key, 'name' => $name, 'key' => mb_strtolower($name), 'unit' => $r->portion_unit];
            })->all();
    }

    private function en(mixed $json): string
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;

        return is_array($decoded) ? (string) ($decoded['en'] ?? '') : (string) $json;
    }
}
