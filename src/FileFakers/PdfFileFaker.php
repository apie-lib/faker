<?php
namespace Apie\Faker\FileFakers;

use Apie\Faker\Interfaces\ApieFileFaker;
use Apie\Faker\Tabular\ColumnType;
use Apie\Faker\Tabular\RandomRecords;
use DateTimeImmutable;
use Faker\Generator;
use Nyholm\Psr7\Stream;

/**
 * Generates a multi page pdf report (A4): a title banner, paragraphs, bullet lists, callouts and a table.
 * It is written by hand with the 14 standard pdf fonts, so no pdf library or fonts are required.
 */
final class PdfFileFaker implements ApieFileFaker
{
    private const WIDTH = 595;
    private const HEIGHT = 842;
    private const MARGIN = 56;
    private const BOTTOM = 80;
    private const CONTENT_WIDTH = self::WIDTH - 2 * self::MARGIN;

    /** @var list<array{float, float, float}> */
    private const ACCENTS = [
        [0.12, 0.29, 0.55],
        [0.0, 0.45, 0.4],
        [0.7, 0.2, 0.25],
        [0.4, 0.2, 0.6],
        [0.85, 0.45, 0.05],
        [0.15, 0.15, 0.2],
    ];

    /** Average glyph width in em for each base font, used to wrap text. Slightly too wide on purpose. */
    private const BODY_FONTS = [
        'Times-Roman' => 0.48,
        'Helvetica' => 0.54,
        'Courier' => 0.6,
    ];

    /** @var list<string> */
    private array $pages = [];
    private string $page = '';
    private float $y = 0;
    /** @var array{float, float, float} */
    private array $accent = [0, 0, 0];
    private string $bodyFont = 'Times-Roman';
    private float $bodyFactor = 0.48;

    public function createOriginalFilename(Generator $faker): string
    {
        return $faker->word() . '.pdf';
    }

    public function createMimeType(): string
    {
        return 'application/pdf';
    }

    public static function isSupported(): bool
    {
        return true;
    }

    /** @return resource */
    public function createResource(Generator $faker, string $originalFilename, string $mimeType): mixed
    {
        $this->pages = [];
        $this->page = '';
        $this->accent = $faker->randomElement(self::ACCENTS);
        $this->bodyFont = $faker->randomElement(array_keys(self::BODY_FONTS));
        $this->bodyFactor = self::BODY_FONTS[$this->bodyFont];

        $title = ucfirst($faker->words($faker->numberBetween(2, 5), true));
        $author = $faker->name();
        $this->writeBanner($faker, $title, $author);

        $sections = ['text', 'text', 'bullets', 'callout', 'table'];
        shuffle($sections);
        array_unshift($sections, 'text');
        foreach (array_slice($sections, 0, $faker->numberBetween(3, 5)) as $section) {
            // a table needs room for its header and a few rows, so the heading is not left alone on a page.
            $this->writeHeading(ucfirst($faker->words($faker->numberBetween(1, 3), true)), $section === 'table' ? 130 : 60);
            match ($section) {
                'bullets' => $this->writeBullets($faker),
                'callout' => $this->writeCallout($faker),
                'table' => $this->writeTable($faker),
                default => $this->writeParagraphs($faker),
            };
        }
        $this->finishPage();

        return Stream::create($this->assemble($faker, $title, $author))->detach();
    }

    private function writeBanner(Generator $faker, string $title, string $author): void
    {
        $this->startPage();
        $this->page .= $this->color($this->accent, true)
            . '0 ' . (self::HEIGHT - 170) . ' ' . self::WIDTH . " 170 re f\n";
        $lines = explode("\n", wordwrap($title, 28, "\n", true));
        $y = self::HEIGHT - 80;
        foreach ($lines as $line) {
            $this->page .= $this->text(self::MARGIN, $y, 'F2', 30, $line, [1, 1, 1]);
            $y -= 36;
        }
        $this->page .= $this->text(
            self::MARGIN,
            self::HEIGHT - 150,
            'F1',
            12,
            $author . '  |  ' . $faker->dateTimeBetween('-2 years')->format('j F Y'),
            [1, 1, 1]
        );
        $this->y = self::HEIGHT - 215;
    }

    private function writeHeading(string $heading, float $space): void
    {
        $this->ensure($space);
        $this->page .= $this->text(self::MARGIN, $this->y, 'F2', 17, $heading, $this->accent);
        $this->y -= 8;
        $this->page .= $this->color($this->accent, false) . '1.2 w ' . self::MARGIN . ' ' . $this->y . ' m '
            . (self::WIDTH - self::MARGIN) . ' ' . $this->y . " l S\n";
        $this->y -= 22;
    }

    private function writeParagraphs(Generator $faker): void
    {
        for ($i = $faker->numberBetween(1, 3); $i > 0; $i--) {
            $this->writeWrapped($faker->paragraph($faker->numberBetween(4, 9)), self::MARGIN, self::CONTENT_WIDTH, 11);
            $this->y -= 8;
        }
    }

    private function writeBullets(Generator $faker): void
    {
        for ($i = $faker->numberBetween(3, 7); $i > 0; $i--) {
            $this->ensure(16);
            $this->page .= $this->color($this->accent, true) . (self::MARGIN + 8) . ' ' . ($this->y + 3.5) . " 3 3 re f\n";
            $this->writeWrapped($faker->sentence($faker->numberBetween(5, 14)), self::MARGIN + 22, self::CONTENT_WIDTH - 22, 11);
            $this->y -= 3;
        }
        $this->y -= 8;
    }

    private function writeCallout(Generator $faker): void
    {
        $text = '"' . rtrim($faker->sentence($faker->numberBetween(8, 16)), '.') . '." - ' . $faker->name();
        $chars = (int) floor((self::CONTENT_WIDTH - 40) / (13 * $this->bodyFactor));
        $lines = explode("\n", wordwrap($text, $chars, "\n", true));
        $height = count($lines) * 18 + 24;
        $this->ensure($height + 10);
        $this->page .= '0.95 0.95 0.97 rg ' . self::MARGIN . ' ' . ($this->y - $height + 12) . ' ' . self::CONTENT_WIDTH . ' ' . $height . " re f\n"
            . $this->color($this->accent, true) . self::MARGIN . ' ' . ($this->y - $height + 12) . ' 4 ' . $height . " re f\n";
        $y = $this->y - 8;
        foreach ($lines as $line) {
            $this->page .= $this->text(self::MARGIN + 20, $y, 'F3', 13, $line, [0.2, 0.2, 0.25]);
            $y -= 18;
        }
        $this->y -= $height + 8;
    }

    private function writeTable(Generator $faker): void
    {
        $records = new RandomRecords($faker, $faker->numberBetween(8, 40), 3, 5);
        $columns = $records->getColumns();
        $width = self::CONTENT_WIDTH / count($columns);
        $chars = (int) floor(($width - 10) / (9 * 0.54));
        $this->tableRow(array_keys($columns), $width, $chars, true, false);
        $odd = false;
        foreach ($records as $record) {
            if ($this->y < self::BOTTOM + 20) {
                $this->nextPage();
                $this->tableRow(array_keys($columns), $width, $chars, true, false);
            }
            $cells = [];
            foreach ($columns as $name => $type) {
                $value = $record[$name];
                $cells[] = match (true) {
                    $value instanceof DateTimeImmutable => $value->format('Y-m-d'),
                    $type === ColumnType::Decimal => number_format((float) $value, 2),
                    default => (string) $value,
                };
            }
            $this->tableRow($cells, $width, $chars, false, $odd = !$odd);
        }
        $this->y -= 10;
    }

    /** @param array<int, string> $cells */
    private function tableRow(array $cells, float $width, int $chars, bool $header, bool $shaded): void
    {
        $height = 18;
        if ($header) {
            $this->page .= $this->color($this->accent, true);
        } elseif ($shaded) {
            $this->page .= "0.94 0.94 0.96 rg\n";
        }
        if ($header || $shaded) {
            $this->page .= self::MARGIN . ' ' . ($this->y - 5) . ' ' . self::CONTENT_WIDTH . ' ' . $height . " re f\n";
        }
        foreach ($cells as $index => $cell) {
            if (mb_strlen($cell) > $chars) {
                $cell = mb_substr($cell, 0, max(1, $chars - 1)) . '.';
            }
            $this->page .= $this->text(
                self::MARGIN + $index * $width + 5,
                $this->y,
                $header ? 'F2' : 'F1',
                9,
                $cell,
                $header ? [1, 1, 1] : [0.1, 0.1, 0.1]
            );
        }
        $this->y -= $height;
    }

    private function writeWrapped(string $text, float $x, float $width, float $size): void
    {
        $chars = max(10, (int) floor($width / ($size * $this->bodyFactor)));
        foreach (explode("\n", wordwrap($text, $chars, "\n", true)) as $line) {
            $this->ensure($size + 6);
            $this->page .= $this->text($x, $this->y, 'F3', $size, $line, [0.1, 0.1, 0.1]);
            $this->y -= $size + 4.5;
        }
    }

    private function ensure(float $height): void
    {
        if ($this->y - $height < self::BOTTOM) {
            $this->nextPage();
        }
    }

    private function startPage(): void
    {
        $this->page = '';
        $this->y = self::HEIGHT - self::MARGIN;
    }

    private function nextPage(): void
    {
        $this->finishPage();
        $this->startPage();
    }

    private function finishPage(): void
    {
        $this->pages[] = $this->page;
    }

    /** @param array{float, float, float}|array<int, int|float> $color */
    private function color(array $color, bool $fill): string
    {
        return sprintf('%.3f %.3f %.3f %s ', $color[0], $color[1], $color[2], $fill ? 'rg' : 'RG');
    }

    /** @param array<int, int|float> $color */
    private function text(float $x, float $y, string $font, float $size, string $text, array $color): string
    {
        return $this->color($color, true) . sprintf('BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET', $font, $size, $x, $y, $this->escape($text)) . "\n";
    }

    private function escape(string $text): string
    {
        $text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return addcslashes($text, "()\\");
    }

    private function assemble(Generator $faker, string $title, string $author): string
    {
        $pageCount = count($this->pages);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [' . implode(' ', array_map(fn (int $i) => (7 + 2 * $i) . ' 0 R', array_keys($this->pages)))
                . '] /Count ' . $pageCount . ' >>',
            3 => '<< /Title (' . $this->escape($title) . ') /Author (' . $this->escape($author) . ') /Subject ('
                . $this->escape(ucfirst($faker->words(3, true))) . ') /Keywords (' . $this->escape(implode(', ', $faker->words(4))) . ') '
                . '/Creator (Apie faker) /Producer (Apie faker) /CreationDate (D:' . $faker->dateTimeBetween('-2 years')->format('YmdHis') . "Z)>>",
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /' . $this->bodyFont . ' /Encoding /WinAnsiEncoding >>',
        ];
        foreach ($this->pages as $index => $content) {
            $footer = $this->color([0.4, 0.4, 0.4], false) . '0.5 w ' . self::MARGIN . ' 62 m ' . (self::WIDTH - self::MARGIN) . " 62 l S\n"
                . $this->text(self::MARGIN, 46, 'F1', 9, $title, [0.4, 0.4, 0.4])
                . $this->text(self::WIDTH - self::MARGIN - 50, 46, 'F1', 9, 'Page ' . ($index + 1) . ' of ' . $pageCount, [0.4, 0.4, 0.4]);
            $objects[7 + 2 * $index] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::WIDTH . ' ' . self::HEIGHT . '] '
                . '/Resources << /Font << /F1 4 0 R /F2 5 0 R /F3 6 0 R >> >> /Contents ' . (8 + 2 * $index) . ' 0 R >>';
            $objects[8 + 2 * $index] = $this->stream($content . $footer);
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $id = strtoupper(md5($title . $author . $pdf));

        return $pdf . 'trailer' . "\n<< /Size " . (count($objects) + 1) . ' /Root 1 0 R /Info 3 0 R /ID [<' . $id . '> <' . $id . ">] >>\n"
            . 'startxref' . "\n" . $xref . "\n%%EOF\n";
    }

    private function stream(string $content): string
    {
        $filter = '';
        if (function_exists('gzcompress')) {
            $content = (string) gzcompress($content);
            $filter = ' /Filter /FlateDecode';
        }

        return '<< /Length ' . strlen($content) . $filter . " >>\nstream\n" . $content . "\nendstream";
    }
}
