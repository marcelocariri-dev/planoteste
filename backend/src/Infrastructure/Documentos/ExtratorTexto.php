<?php

namespace Src\Infrastructure\Documentos;

/**
 * Extrai texto de arquivos do cofre quando possível (texto puro e .docx).
 */
final class ExtratorTexto
{
    public const EXTENSOES_TEXTO = ['txt', 'md', 'csv', 'json', 'xml', 'html', 'htm', 'yml', 'yaml', 'sql', 'log', 'feature'];

    public static function extrair(string $bytes, string $nomeArquivo, string $mime): ?string
    {
        $ext = strtolower(pathinfo($nomeArquivo, PATHINFO_EXTENSION));

        if ($ext === 'docx') {
            return self::docx($bytes);
        }
        if (in_array($ext, self::EXTENSOES_TEXTO, true) || str_starts_with($mime, 'text/')) {
            return mb_check_encoding($bytes, 'UTF-8') ? $bytes : mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');
        }

        return null;
    }

    private static function docx(string $bytes): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($tmp, $bytes);
        try {
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                return null;
            }
            $xml = $zip->getFromName('word/document.xml') ?: '';
            $zip->close();
            $xml = preg_replace(['#</w:p>#', '#<w:tab/>#', '#<w:br/>#'], ["\n", "\t", "\n"], $xml);

            return trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8')) ?: null;
        } finally {
            @unlink($tmp);
        }
    }
}
