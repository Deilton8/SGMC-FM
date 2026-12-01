<?php

declare(strict_types=1);

namespace App\Modules\Configuracoes\Services;

use App\Core\BusinessException;

/** Guarda o logotipo em public/uploads com validação rigorosa (tipo real da imagem, tamanho e dimensões). */
final class LogotipoService
{
    private const MAX_BYTES = 307200; // 300 KB
    private const MAX_PIXELS = 1200;
    private const TIPOS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    /**
     * @param array<string, mixed> $ficheiro entrada de $_FILES
     * @return string caminho relativo a public/ (ex.: uploads/logo-ab12.png)
     */
    public function guardar(array $ficheiro, ?string $anterior): string
    {
        if (($ficheiro['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new BusinessException('Não foi possível receber o ficheiro do logotipo. Tente uma imagem mais pequena.');
        }
        $tmp = (string) $ficheiro['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new BusinessException('Ficheiro de logotipo inválido.');
        }
        $conteudo = file_get_contents($tmp);
        if ($conteudo === false) {
            throw new BusinessException('Não foi possível ler o ficheiro do logotipo.');
        }

        return $this->guardarConteudo($conteudo, $anterior);
    }

    /**
     * Valida (pelo conteúdo real, nunca pela extensão) e grava uma imagem de logotipo.
     *
     * @return string caminho relativo a public/ (ex.: uploads/logo-ab12.png)
     */
    public function guardarConteudo(string $conteudo, ?string $anterior): string
    {
        if (strlen($conteudo) > self::MAX_BYTES) {
            throw new BusinessException('O logotipo não pode ultrapassar 300 KB. Reduza a imagem (sugestão: 200×200 px).');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($conteudo);
        $info = @getimagesizefromstring($conteudo);
        if (!isset(self::TIPOS[$mime]) || $info === false || $info[0] > self::MAX_PIXELS || $info[1] > self::MAX_PIXELS) {
            throw new BusinessException('Use uma imagem PNG, JPG ou WebP com no máximo 1200×1200 píxeis.');
        }

        $diretorio = PUBLIC_PATH . '/uploads';
        if (!is_dir($diretorio) && !mkdir($diretorio, 0755, true)) {
            throw new BusinessException('Não foi possível criar a pasta de uploads.');
        }
        $nome = 'logo-' . bin2hex(random_bytes(6)) . '.' . self::TIPOS[$mime];
        if (file_put_contents($diretorio . '/' . $nome, $conteudo) === false) {
            throw new BusinessException('Não foi possível guardar o logotipo. Verifique as permissões da pasta public/uploads.');
        }
        @chmod($diretorio . '/' . $nome, 0644);
        $this->remover($anterior);

        return 'uploads/' . $nome;
    }

    public function remover(?string $caminho): void
    {
        if ($caminho !== null && preg_match('#^uploads/logo-[a-f0-9]{12}\.(png|jpg|webp)$#', $caminho) === 1) {
            @unlink(PUBLIC_PATH . '/' . $caminho);
        }
    }
}
