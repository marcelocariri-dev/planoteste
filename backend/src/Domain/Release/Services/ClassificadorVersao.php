<?php

namespace Src\Domain\Release\Services;

use Src\Domain\Release\Enums\TipoRelease;
use Src\Domain\Shared\Exceptions\DomainException;

/**
 * Classifica a versão do Flow: X.YY.00 = release; X.YY.NN (NN > 0) = hotfix; qualquer outra = outro (BUG, MELHORIA...).
 */
final class ClassificadorVersao
{
    /** @return array{versao: string, versao_git: ?string, tipo: string, branch: ?string} */
    public static function classificar(string $versao): array
    {
        $versao = trim($versao);
        if ($versao === '') {
            throw new DomainException('Informe a versão (ex.: 3.07.02).');
        }

        if (preg_match('/^0?(\d+)\.(\d{2})\.(\d{2})$/', $versao, $m)) {
            $normalizada = sprintf('%d.%s.%s', (int) $m[1], $m[2], $m[3]);
            $git = sprintf('%02d.%s.%s', (int) $m[1], $m[2], $m[3]);
            $ehRelease = $m[3] === '00';

            return [
                'versao' => $normalizada,
                'versao_git' => $git,
                'tipo' => ($ehRelease ? TipoRelease::RELEASE : TipoRelease::HOTFIX)->value,
                'branch' => ($ehRelease ? 'release/' : 'hotfix/') . $git,
            ];
        }

        return ['versao' => mb_substr($versao, 0, 50), 'versao_git' => null, 'tipo' => TipoRelease::OUTRO->value, 'branch' => null];
    }
}
