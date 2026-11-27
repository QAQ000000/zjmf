<?php

namespace Tests\Fixtures;

class ContractSigningPdfOutput
{
    public static array $seals = [];
    public static array $outputs = [];
    public static bool $failOutput = false;

    public function Output(string $path, string $mode): string
    {
        if (self::$failOutput) {
            throw new \RuntimeException('Synthetic PDF output failure');
        }
        file_put_contents($path, "%PDF-1.4\nSynthetic contract PDF\n");
        self::$outputs[] = $path;
        return '';
    }

    public function getPageWidth(): int { return 210; }
    public function getPageHeight(): int { return 297; }
    public function getNumPages(): int { return 1; }
    public function getY(): int { return 100; }
    public function SetFont(...$args): void {}
    public function lastPage(): void {}
    public function AddPage(): void {}
    public function writeHTML(...$args): void {}
}
