<?php

namespace App\Services\Theme;

final class ThemePresentation
{
    public static function osIcon(mixed $name): string
    {
        return [
            'windows' => '1', 'centos' => '2', 'ubuntu' => '3', 'debian' => '4',
            'esxi' => '5', 'xenserver' => '6', 'freebsd' => '7', 'fedora' => '8',
        ][strtolower(is_scalar($name) ? (string) $name : '')] ?? '9';
    }

    public static function downloadIcon(mixed $type): string
    {
        return match ((string) $type) {
            '1' => 'mdi mdi-folder-zip text-warning',
            '2' => 'mdi mdi-image text-success',
            '3' => 'mdi mdi-text-box text-muted',
            default => '',
        };
    }

    public static function avatar(array $depot, array $user, string $assetRoot): string
    {
        if (($depot['Ava'] ?? null) == '1') {
            return ThemeOutput::url($depot['Avatar'] ?? '', true);
        }
        if (!empty($user['qq'])) {
            return '//q2.qlogo.cn/headimg_dl?dst_uin='.$user['qq'].'&spec=100';
        }
        return !empty($depot['Avatar'])
            ? ThemeOutput::url($depot['Avatar'], true)
            : BladeRenderer::assetUrl($assetRoot, 'assets/images/avatar.svg');
    }
}
