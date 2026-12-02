<?php
namespace Apie\Faker\FileFakers;

use Apie\Faker\Interfaces\ApieFileFaker;
use Faker\Generator;
use Nyholm\Psr7\Stream;

/**
 * Generates a valid TrueType font with a random family name and random star shaped glyphs mapped to A, B, C, ...
 */
final class TtfFileFaker implements ApieFileFaker
{
    private const UNITS_PER_EM = 1000;
    private const FIRST_CHAR = 0x41;
    private const ASCENT = 800;
    private const DESCENT = -200;

    public function createOriginalFilename(Generator $faker): string
    {
        return $faker->word() . '.ttf';
    }

    public function createMimeType(): string
    {
        return 'font/ttf';
    }

    public static function isSupported(): bool
    {
        return true;
    }

    /** @return resource */
    public function createResource(Generator $faker, string $originalFilename, string $mimeType): mixed
    {
        $glyphCount = $faker->numberBetween(5, 26);
        $glyphs = [$this->notdefContours()];
        for ($i = 0; $i < $glyphCount; $i++) {
            $glyphs[] = [$this->randomContour($faker)];
        }

        $glyf = '';
        $loca = '';
        $metrics = '';
        $bounds = [PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MIN, PHP_INT_MIN];
        $maxPoints = 0;
        $maxContours = 0;
        $advanceMax = 0;
        foreach ($glyphs as $contours) {
            $loca .= pack('N', strlen($glyf));
            [$data, $box] = $this->encodeGlyph($contours);
            $glyf .= $data;
            $advance = $box[2] + 100;
            $advanceMax = max($advanceMax, $advance);
            $metrics .= pack('nn', $advance, $box[0]);
            $bounds = [min($bounds[0], $box[0]), min($bounds[1], $box[1]), max($bounds[2], $box[2]), max($bounds[3], $box[3])];
            $maxPoints = max($maxPoints, array_sum(array_map('count', $contours)));
            $maxContours = max($maxContours, count($contours));
        }
        $loca .= pack('N', strlen($glyf));
        $numGlyphs = count($glyphs);

        $now = time() + 2082844800;
        $head = pack('NNNN', 0x00010000, 0x00010000, 0, 0x5F0F3CF5)
            . pack('nn', 0b11, self::UNITS_PER_EM)
            . pack('JJ', $now, $now)
            . pack('nnnn', ...$bounds)
            . pack('nnnnnn', 0, 8, 2, 1, 0, 0);
        $hhea = pack('N', 0x00010000)
            . pack('nnn', self::ASCENT, self::DESCENT & 0xFFFF, 0)
            . pack('nnnn', $advanceMax, $bounds[0], 0, $bounds[2])
            . pack('nnn', 1, 0, 0)
            . pack('nnnn', 0, 0, 0, 0)
            . pack('nn', 0, $numGlyphs);
        $maxp = pack('Nn', 0x00010000, $numGlyphs)
            . pack('nnnnnnnnnnnnn', $maxPoints, $maxContours, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0);
        $os2 = pack('nnnnn', 0, 500, 400, 5, 0)
            . pack('nnnnnnnn', 650, 600, 0, 75, 650, 600, 0, 350)
            . pack('nnn', 50, 300, 0)
            . str_repeat("\0", 10)
            . pack('NNNN', 1, 0, 0, 0)
            . 'NONE'
            . pack('nnnnnnnn', 0x40, self::FIRST_CHAR, self::FIRST_CHAR + $numGlyphs - 2, self::ASCENT, self::DESCENT & 0xFFFF, 0, self::ASCENT, -self::DESCENT);
        $post = pack('NNnnNNNNN', 0x00030000, 0, -100, 50, 0, 0, 0, 0, 0);

        $tables = [
            'OS/2' => $os2,
            'cmap' => $this->createCmap($numGlyphs - 1),
            'glyf' => $glyf,
            'head' => $head,
            'hhea' => $hhea,
            'hmtx' => $metrics,
            'loca' => $loca,
            'maxp' => $maxp,
            'name' => $this->createName($faker),
            'post' => $post,
        ];

        return Stream::create($this->assemble($tables))->detach();
    }

    /** @return array<int, array<int, array{int, int}>> */
    private function notdefContours(): array
    {
        // outer contour clockwise, inner contour counter clockwise so it is a hole.
        return [
            [[50, 0], [50, 700], [450, 700], [450, 0]],
            [[100, 50], [400, 50], [400, 650], [100, 650]],
        ];
    }

    /** @return array<int, array{int, int}> */
    private function randomContour(Generator $faker): array
    {
        $points = $faker->numberBetween(5, 12);
        $centerX = 300;
        $centerY = 350;
        $contour = [];
        // decreasing angles give a clockwise contour, which TrueType requires for outer contours.
        for ($i = 0; $i < $points; $i++) {
            $angle = 2 * M_PI * (1 - $i / $points);
            $radius = $faker->numberBetween(120, 1000) / 1000 * ($i % 2 === 0 ? 1 : 0.55);
            $contour[] = [
                (int) round($centerX + cos($angle) * 250 * $radius),
                (int) round($centerY + sin($angle) * 350 * $radius),
            ];
        }
        return $contour;
    }

    /**
     * @param array<int, array<int, array{int, int}>> $contours
     * @return array{string, array{int, int, int, int}}
     */
    private function encodeGlyph(array $contours): array
    {
        $xs = [];
        $ys = [];
        $endPoints = '';
        $total = 0;
        foreach ($contours as $contour) {
            foreach ($contour as [$x, $y]) {
                $xs[] = $x;
                $ys[] = $y;
            }
            $total += count($contour);
            $endPoints .= pack('n', $total - 1);
        }
        $box = [min($xs), min($ys), max($xs), max($ys)];
        $xData = '';
        $yData = '';
        $previousX = 0;
        $previousY = 0;
        foreach ($xs as $i => $x) {
            $xData .= pack('n', $x - $previousX);
            $yData .= pack('n', $ys[$i] - $previousY);
            $previousX = $x;
            $previousY = $ys[$i];
        }
        // flag 1: on curve point with 16 bit x and y deltas.
        $data = pack('nnnnn', count($contours), ...$box) . $endPoints . pack('n', 0)
            . str_repeat("\x01", $total) . $xData . $yData;

        return [$this->pad($data), $box];
    }

    private function createCmap(int $characterCount): string
    {
        $last = self::FIRST_CHAR + $characterCount - 1;
        // format 4 with a segment for the characters and the required terminating segment.
        $subtable = pack('nnn', 4, 32, 0)
            . pack('nnnn', 4, 4, 1, 0)
            . pack('nn', $last, 0xFFFF) . pack('n', 0)
            . pack('nn', self::FIRST_CHAR, 0xFFFF)
            . pack('nn', 1 - self::FIRST_CHAR, 1)
            . pack('nn', 0, 0);

        return pack('nn', 0, 1) . pack('nnN', 3, 1, 12) . $subtable;
    }

    private function createName(Generator $faker): string
    {
        $family = ucfirst($faker->word()) . ucfirst($faker->word());
        $strings = [
            1 => $family,
            2 => 'Regular',
            3 => $family . ' ' . $faker->numerify('####') . ' Regular',
            4 => $family . ' Regular',
            5 => 'Version 1.0',
            6 => $family . '-Regular',
        ];
        $records = '';
        $storage = '';
        foreach ($strings as $id => $string) {
            $encoded = mb_convert_encoding($string, 'UTF-16BE', 'UTF-8');
            $records .= pack('nnnnnn', 3, 1, 0x409, $id, strlen($encoded), strlen($storage));
            $storage .= $encoded;
        }

        return pack('nnn', 0, count($strings), 6 + 12 * count($strings)) . $records . $storage;
    }

    /** @param array<string, string> $tables */
    private function assemble(array $tables): string
    {
        $count = count($tables);
        $entrySelector = (int) floor(log($count, 2));
        $searchRange = 16 * (2 ** $entrySelector);
        $header = pack('Nnnnn', 0x00010000, $count, $searchRange, $entrySelector, $count * 16 - $searchRange);

        $offset = 12 + 16 * $count;
        $directory = '';
        $body = '';
        $headOffset = 0;
        foreach ($tables as $tag => $data) {
            if ($tag === 'head') {
                $headOffset = strlen($body);
            }
            $directory .= $tag . pack('NNN', $this->checksum($data), $offset + strlen($body), strlen($data));
            $body .= $this->pad($data);
        }
        $font = $header . $directory . $body;
        $adjustment = (0xB1B0AFBA - $this->checksum($font)) & 0xFFFFFFFF;

        return substr_replace($font, pack('N', $adjustment), $offset + $headOffset + 8, 4);
    }

    private function pad(string $data): string
    {
        return $data . str_repeat("\0", (4 - strlen($data) % 4) % 4);
    }

    private function checksum(string $data): int
    {
        $sum = 0;
        foreach (unpack('N*', $this->pad($data)) as $value) {
            $sum = ($sum + $value) & 0xFFFFFFFF;
        }
        return $sum;
    }
}
