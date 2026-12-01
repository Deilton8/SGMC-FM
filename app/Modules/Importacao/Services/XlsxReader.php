<?php

declare(strict_types=1);

namespace App\Modules\Importacao\Services;

use App\Core\BusinessException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Leitor mínimo de .xlsx em PHP puro (ZipArchive + SimpleXML), sem bibliotecas.
 * Devolve, por folha, uma lista de linhas associativas (cabeçalho da 1ª linha => valor em texto).
 *
 * Segurança: limites de tamanho/nº de entradas (anti zip-bomb) e recusa de XML com DOCTYPE/ENTITY (anti XXE).
 */
final class XlsxReader
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const MAX_ENTRADAS = 300;
    private const MAX_BYTES_DESCOMPRIMIDOS = 60_000_000;

    /** @return array<string, list<array<string, string|null>>> */
    public function ler(string $arquivo): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new BusinessException('A extensão PHP "zip" não está ativa. Ative-a em cPanel > Selecionar versão do PHP > Extensões.');
        }
        $zip = new ZipArchive();
        if ($zip->open($arquivo, ZipArchive::RDONLY) !== true) {
            throw new BusinessException('O arquivo não é um .xlsx válido (não foi possível abri-lo).');
        }

        try {
            $this->verificarLimites($zip);
            $workbook = $this->xml($zip, 'xl/workbook.xml') ?? throw new BusinessException('O arquivo não parece ser uma pasta de trabalho do Excel (.xlsx).');
            $rels = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
            $alvos = [];
            foreach ($rels?->children() ?? [] as $rel) {
                $atributos = $rel->attributes();
                $alvos[(string) $atributos['Id']] = ltrim((string) $atributos['Target'], '/');
            }
            $textos = $this->textosPartilhados($zip);

            $folhas = [];
            foreach ($workbook->children(self::NS_MAIN)->sheets->sheet ?? [] as $folha) {
                $nome = trim((string) $folha->attributes()['name']); // attributes() sem namespace: após children($ns) o acesso ['x'] procuraria o atributo nesse namespace
                $id = (string) $folha->attributes(self::NS_REL)['id'];
                $alvo = $alvos[$id] ?? null;
                if ($alvo === null) {
                    continue;
                }
                $caminho = str_starts_with($alvo, 'xl/') ? $alvo : 'xl/' . $alvo;
                $xml = $this->xml($zip, $caminho);
                if ($xml !== null) {
                    $folhas[$nome] = $this->linhas($xml, $textos);
                }
            }

            return $folhas;
        } finally {
            $zip->close();
        }
    }

    private function verificarLimites(ZipArchive $zip): void
    {
        if ($zip->numFiles > self::MAX_ENTRADAS) {
            throw new BusinessException('O arquivo contém entradas a mais para ser um .xlsx normal.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        if ($total > self::MAX_BYTES_DESCOMPRIMIDOS) {
            throw new BusinessException('O arquivo descomprimido é grande demais (limite de 60 MB).');
        }
    }

    private function xml(ZipArchive $zip, string $caminho): ?SimpleXMLElement
    {
        $conteudo = $zip->getFromName($caminho);
        if ($conteudo === false) {
            return null;
        }
        if (stripos($conteudo, '<!DOCTYPE') !== false || stripos($conteudo, '<!ENTITY') !== false) {
            throw new BusinessException('O arquivo contém XML não permitido.');
        }
        $xml = simplexml_load_string($conteudo, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

        return $xml === false ? null : $xml;
    }

    /** @return list<string> */
    private function textosPartilhados(ZipArchive $zip): array
    {
        $xml = $this->xml($zip, 'xl/sharedStrings.xml');
        $textos = [];
        foreach ($xml?->children(self::NS_MAIN) ?? [] as $si) {
            $textos[] = $this->textoDe($si);
        }

        return $textos;
    }

    /** Concatena <t> (e <r><t>) ignorando a fonética (<rPh>). */
    private function textoDe(SimpleXMLElement $no): string
    {
        $filhos = $no->children(self::NS_MAIN);
        $texto = isset($filhos->t) ? (string) $filhos->t : '';
        foreach ($filhos->r ?? [] as $run) {
            $texto .= (string) $run->children(self::NS_MAIN)->t;
        }

        return $texto;
    }

    /**
     * @param list<string> $textos
     * @return list<array<string, string|null>>
     */
    private function linhas(SimpleXMLElement $folha, array $textos): array
    {
        $cabecalho = null;
        $resultado = [];

        foreach ($folha->children(self::NS_MAIN)->sheetData->row ?? [] as $linha) {
            $celulas = [];
            foreach ($linha->c as $c) {
                $indice = $this->indiceColuna((string) $c->attributes()['r']);
                $celulas[$indice] = $this->valor($c, $textos);
            }
            if ($cabecalho === null) {
                $cabecalho = [];
                foreach ($celulas as $i => $nome) {
                    if ($nome !== null && trim($nome) !== '') {
                        $cabecalho[$i] = trim($nome);
                    }
                }
                continue;
            }
            $registo = [];
            $temDados = false;
            foreach ($cabecalho as $i => $nome) {
                $v = $celulas[$i] ?? null;
                if ($v !== null && $v !== '') {
                    $temDados = true;
                }
                $registo[$nome] = $v === '' ? null : $v;
            }
            if ($temDados) {
                $resultado[] = $registo;
            }
        }

        return $resultado;
    }

    /** @param list<string> $textos */
    private function valor(SimpleXMLElement $c, array $textos): ?string
    {
        $tipo = (string) $c->attributes()['t'];
        $filhos = $c->children(self::NS_MAIN);

        return match ($tipo) {
            's'         => $textos[(int) $filhos->v] ?? null,
            'inlineStr' => $this->textoDe($filhos->is),
            'b'         => (string) $filhos->v === '1' ? '1' : '0',
            'e'         => null,
            'str'       => isset($filhos->v) ? (string) $filhos->v : null,
            default     => isset($filhos->v) ? $this->numero((string) $filhos->v) : null,
        };
    }

    /** Números em notação científica (8.27233067E8) passam a decimal normal. */
    private function numero(string $v): string
    {
        if (is_numeric($v) && stripos($v, 'e') !== false) {
            return rtrim(rtrim(number_format((float) $v, 10, '.', ''), '0'), '.');
        }

        return $v;
    }

    /** "AB12" => 27 (A=0). */
    private function indiceColuna(string $referencia): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($referencia), $m);
        $n = 0;
        foreach (str_split($m[1] ?? 'A') as $letra) {
            $n = $n * 26 + (ord($letra) - 64);
        }

        return $n - 1;
    }
}
