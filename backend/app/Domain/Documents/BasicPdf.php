<?php

namespace App\Domain\Documents;

/**
 * Rendu PDF minimal sans dépendance (renderer « basic ») : texte brut Helvetica, A4, pagination
 * simple. Il n'utilise PAS le fichier du modèle institutionnel (mise en page, logo, cachet) :
 * ce rendu exige une bibliothèque PDF et un format de positionnement des champs non encore
 * décidés (KNOWN_ISSUES). Aucune signature n'est simulée (F-DOC-01 « pas de signature inventée »).
 */
final class BasicPdf
{
    private const LINES_PER_PAGE = 48;

    /** @param list<string> $lines */
    public static function render(string $title, array $lines): string
    {
        $pages = array_chunk($lines, self::LINES_PER_PAGE) ?: [[]];
        $objects = [];
        // 1 catalogue, 2 arbre des pages, 3 police ; puis contenu+page par page.
        $kids = [];
        $n = 4;
        foreach ($pages as $index => $chunk) {
            $stream = "BT\n/F1 11 Tf\n14 TL\n56 790 Td\n";
            if ($index === 0) {
                $stream .= "/F1 15 Tf\n(".self::text($title).") Tj\n/F1 11 Tf\nT*\nT*\n";
            }
            foreach ($chunk as $line) {
                $stream .= '('.self::text($line).") Tj\nT*\n";
            }
            $stream .= "ET\n";
            $objects[$n] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
            $objects[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$n.' 0 R >>';
            $kids[] = ($n + 1).' 0 R';
            $n += 2;
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** UTF-8 → WinAnsi, échappement des délimiteurs PDF, longueur bornée par ligne. */
    private static function text(string $value): string
    {
        $value = mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '', 0, 95);
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $value);

        return strtr($encoded === false ? $value : $encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }
}
