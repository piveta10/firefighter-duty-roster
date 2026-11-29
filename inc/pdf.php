<?php
/*
 * Gerador de PDF mínimo (A4), sem bibliotecas externas.
 * Suporta texto Helvetica/Helvetica-Bold com acentos, retângulos, linhas e imagem JPEG.
 * Coordenadas em milímetros a partir do canto superior esquerdo.
 */
class PdfSimples {
    private array $paginas = [];
    private string $atual = '';
    private ?array $img = null;
    public float $w = 210, $h = 297;
    private const K = 2.834645669; // mm -> pt

    public function novaPagina(): void {
        if ($this->atual !== '') $this->paginas[] = $this->atual;
        $this->atual = '';
    }
    private function n(float $v): string { return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'); }
    private function x(float $mm): string { return $this->n($mm * self::K); }
    private function y(float $mm): string { return $this->n(($this->h - $mm) * self::K); }
    private function cor(array $rgb, bool $fill): string {
        return implode(' ', array_map(fn($c) => $this->n($c / 255), $rgb)) . ($fill ? ' rg' : ' RG');
    }
    private function enc(string $s): string {
        $s = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s);
    }
    /* Largura aproximada do texto em mm (Helvetica) */
    public function largura(string $s, float $tam, bool $negrito = false): float {
        $larg = 0;
        foreach (mb_str_split($s) as $ch) {
            if (ctype_digit($ch) || in_array($ch, ['h', 'n', 'o', 'p', 'q', 'b', 'd', 'e', 'a', 'g', 'u'], true)) $w = 556;
            elseif (in_array($ch, [' ', '.', ',', ':', ';', 'i', 'l', 'j', 'I', '|', '!', "'"], true)) $w = 278;
            elseif (in_array($ch, ['f', 't', 'r', '/', '-', '(', ')'], true)) $w = 333;
            elseif (in_array($ch, ['m', 'M', 'W'], true)) $w = 833;
            elseif (in_array($ch, ['w'], true)) $w = 722;
            elseif ($ch === mb_strtoupper($ch) && $ch !== mb_strtolower($ch)) $w = 680;
            else $w = 500;
            $larg += $negrito ? $w * 1.05 : $w;
        }
        return $larg / 1000 * $tam / self::K;
    }
    public function texto(float $x, float $y, string $s, float $tam = 10, bool $negrito = false, array $cor = [30, 30, 30], string $alin = 'L'): void {
        if ($alin === 'R') $x -= $this->largura($s, $tam, $negrito);
        if ($alin === 'C') $x -= $this->largura($s, $tam, $negrito) / 2;
        $f = $negrito ? 'F2' : 'F1';
        $this->atual .= 'BT ' . $this->cor($cor, true) . " /$f " . $this->n($tam) . ' Tf ' . $this->x($x) . ' ' . $this->y($y) . ' Td (' . $this->enc($s) . ") Tj ET\n";
    }
    /* Corta o texto para caber na largura */
    public function caber(string $s, float $max, float $tam, bool $negrito = false): string {
        if ($this->largura($s, $tam, $negrito) <= $max) return $s;
        while (mb_strlen($s) > 1 && $this->largura($s . '…', $tam, $negrito) > $max) $s = mb_substr($s, 0, -1);
        return rtrim($s) . '…';
    }
    public function retangulo(float $x, float $y, float $w, float $h, array $cor): void {
        $this->atual .= $this->cor($cor, true) . ' ' . $this->x($x) . ' ' . $this->y($y + $h) . ' ' . $this->n($w * self::K) . ' ' . $this->n($h * self::K) . " re f\n";
    }
    public function linha(float $x1, float $y1, float $x2, float $y2, array $cor = [220, 220, 220], float $esp = 0.3): void {
        $this->atual .= $this->cor($cor, false) . ' ' . $this->n($esp * self::K) . ' w ' . $this->x($x1) . ' ' . $this->y($y1) . ' m ' . $this->x($x2) . ' ' . $this->y($y2) . " l S\n";
    }
    /* Uma única imagem JPEG (o brasão), reutilizada em todas as páginas */
    public function imagem(string $arquivo, float $x, float $y, float $w): void {
        if (!$this->img) {
            $info = getimagesize($arquivo);
            $this->img = ['dados' => file_get_contents($arquivo), 'w' => $info[0], 'h' => $info[1], 'cs' => ($info['channels'] ?? 3) === 1 ? 'DeviceGray' : 'DeviceRGB'];
        }
        $h = $w * $this->img['h'] / $this->img['w'];
        $this->atual .= 'q ' . $this->n($w * self::K) . ' 0 0 ' . $this->n($h * self::K) . ' ' . $this->x($x) . ' ' . $this->y($y + $h) . " cm /Im1 Do Q\n";
    }

    public function saida(): string {
        $this->paginas[] = $this->atual;
        $obj = []; // índice => conteúdo
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $prox = 5;
        $xobj = '';
        if ($this->img) {
            $obj[5] = "<< /Type /XObject /Subtype /Image /Width {$this->img['w']} /Height {$this->img['h']} /ColorSpace /{$this->img['cs']} /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($this->img['dados']) . " >>\nstream\n" . $this->img['dados'] . "\nendstream";
            $xobj = ' /XObject << /Im1 5 0 R >>';
            $prox = 6;
        }
        $kids = [];
        foreach ($this->paginas as $conteudo) {
            $c = gzcompress($conteudo);
            $obj[$prox] = '<< /Length ' . strlen($c) . " /Filter /FlateDecode >>\nstream\n" . $c . "\nendstream";
            $obj[$prox + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->n($this->w * self::K) . ' ' . $this->n($this->h * self::K) . "] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>$xobj >> /Contents $prox 0 R >>";
            $kids[] = ($prox + 1) . ' 0 R';
            $prox += 2;
        }
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($obj);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offs = [];
        foreach ($obj as $i => $o) { $offs[$i] = strlen($pdf); $pdf .= "$i 0 obj\n$o\nendobj\n"; }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
        foreach ($offs as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
        $pdf .= 'trailer << /Size ' . (count($obj) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }
}
