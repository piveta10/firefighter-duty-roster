<?php
/*
 * Leitura de planilha para importar Fibras, sem bibliotecas externas.
 * Aceita .xlsx (Excel) e .csv. Procura linhas em que a 1ª coluna é um número
 * (a Fibra) e a 2ª é um nome. Colunas opcionais "Função", "Unidade" e "Perfil" são lidas
 * pelo título do cabeçalho, se existirem.
 */
function ler_planilha(string $arquivo, string $nomeOriginal): array {
    $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    $linhas = $ext === 'csv' ? ler_csv($arquivo) : ler_xlsx($arquivo);
    $colFuncao = $colPerfil = $colUnidade = null;
    $saida = [];
    foreach ($linhas as $l) {
        foreach ($l as $i => $v) {
            $t = mb_strtolower(trim((string)$v));
            if (in_array($t, ['função', 'funcao', 'funções', 'funcoes'], true)) $colFuncao = $i;
            if ($t === 'perfil') $colPerfil = $i;
            if ($t === 'unidade') $colUnidade = $i;
        }
        $fibra = trim((string)($l[0] ?? ''));
        $nome = trim(preg_replace('/\s+/u', ' ', (string)($l[1] ?? '')));
        if (preg_match('/^\d+(\.0+)?$/', $fibra)) $fibra = (string)(int)$fibra;
        if (!preg_match('/^[A-Za-z]?-?\d{1,10}$/', $fibra) || $nome === '' || is_numeric($nome)) continue;
        $f = mb_strtolower((string)($colFuncao !== null ? ($l[$colFuncao] ?? '') : ''));
        $saida[] = [
            'fibra' => $fibra, 'nome' => $nome,
            'funcoes' => $colFuncao === null ? null : [
                'motorista' => str_contains($f, 'motorista') ? 1 : 0,
                'bombeiro' => str_contains($f, 'bombeiro') ? 1 : 0,
                'socorrista' => str_contains($f, 'socorr') ? 1 : 0,
                'estagiario' => (str_contains($f, 'estagi')) ? 1 : 0,
            ],
            'unidade' => $colUnidade !== null && preg_match('/(\d+)/', (string)($l[$colUnidade] ?? ''), $mm) ? (int)$mm[1] : null,
            'admin' => $colPerfil !== null && str_contains(mb_strtolower((string)($l[$colPerfil] ?? '')), 'admin') ? 1 : null,
        ];
    }
    return $saida;
}

function ler_csv(string $arquivo): array {
    $txt = file_get_contents($arquivo);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    $txt = preg_replace('/^\xEF\xBB\xBF/', '', $txt);
    $sep = substr_count($txt, ';') > substr_count($txt, ',') ? ';' : ',';
    $out = [];
    foreach (preg_split('/\r\n|\n|\r/', $txt) as $linha) if (trim($linha) !== '') $out[] = str_getcsv($linha, $sep);
    return $out;
}

function ler_xlsx(string $arquivo): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('O servidor não tem a extensão Zip do PHP. Salve a planilha como CSV e importe de novo.');
    $zip = new ZipArchive();
    if ($zip->open($arquivo) !== true) throw new RuntimeException('Não foi possível abrir a planilha. Confira se é um arquivo .xlsx.');
    $strings = [];
    $ss = $zip->statName('xl/sharedStrings.xml');
    if ($ss && $ss['size'] > 30 * 1024 * 1024) { $zip->close(); throw new RuntimeException('Planilha grande demais para importar.'); }
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($xml);
        foreach ($sx->si as $si) {
            $t = '';
            if (isset($si->t)) $t = (string)$si->t;
            foreach ($si->r as $r) $t .= (string)$r->t;
            $strings[] = $t;
        }
    }
    // primeira aba
    $sheet = 'xl/worksheets/sheet1.xml';
    if (($rels = $zip->getFromName('xl/_rels/workbook.xml.rels')) !== false && ($wb = $zip->getFromName('xl/workbook.xml')) !== false) {
        $w = simplexml_load_string($wb);
        $w->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $first = $w->xpath('//m:sheets/m:sheet')[0] ?? null;
        if ($first) {
            $rid = (string)$first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach (simplexml_load_string($rels)->Relationship as $rel) {
                if ((string)$rel['Id'] === $rid) $sheet = 'xl/' . ltrim(str_replace('/xl/', '', (string)$rel['Target']), '/');
            }
        }
    }
    // Proteção contra arquivo "bomba" (compactado minúsculo que vira gigante)
    foreach ([$sheet, 'xl/sharedStrings.xml'] as $nomeInt) {
        $st = $zip->statName($nomeInt);
        if ($st && $st['size'] > 30 * 1024 * 1024) { $zip->close(); throw new RuntimeException('Planilha grande demais para importar.'); }
    }
    $xml = $zip->getFromName($sheet);
    $zip->close();
    if ($xml === false) throw new RuntimeException('A planilha está vazia.');
    $sx = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    if ($sx === false) throw new RuntimeException('Não foi possível ler a planilha.');
    $out = [];
    foreach ($sx->sheetData->row as $row) {
        $l = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $col = 0;
            foreach (str_split(preg_replace('/\d/', '', $ref)) as $ch) $col = $col * 26 + (ord($ch) - 64);
            $tipo = (string)$c['t'];
            $v = isset($c->v) ? (string)$c->v : (isset($c->is->t) ? (string)$c->is->t : '');
            if ($tipo === 's') $v = $strings[(int)$v] ?? '';
            $l[$col - 1] = $v;
        }
        if ($l) { ksort($l); $out[] = $l + array_fill(0, max(array_keys($l)) + 1, ''); }
    }
    return $out;
}
