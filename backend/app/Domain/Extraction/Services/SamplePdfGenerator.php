<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

final class SamplePdfGenerator
{
    /**
     * @param  array<int, string>  $lines
     */
    public function generate(string $title, array $lines): string
    {
        $contentLines = [
            'BT',
            '/F1 14 Tf',
            '48 790 Td',
            '('.$this->escapePdfText($title).') Tj',
            '/F1 10 Tf',
            '15 TL',
            '0 -24 Td',
        ];

        foreach ($lines as $line) {
            foreach ($this->wrapLine($line, 86) as $segment) {
                $contentLines[] = '('.$this->escapePdfText($segment).') Tj';
                $contentLines[] = 'T*';
            }
        }

        $contentLines[] = 'ET';
        $stream = implode("\n", $contentLines);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            5 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    /**
     * @return array<int, string>
     */
    private function wrapLine(string $line, int $width): array
    {
        if (trim($line) === '') {
            return [' '];
        }

        $wrapped = wordwrap($line, $width, "\n", true);

        return explode("\n", $wrapped);
    }

    private function escapePdfText(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        $encoded = $converted !== false ? $converted : $text;

        return str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            $encoded,
        );
    }
}
