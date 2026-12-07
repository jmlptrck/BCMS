<?php

namespace App\Services;

use RuntimeException;

class WindowsDpapi
{
    public function protect(string $value): string
    {
        return $this->transform($value, 'Protect');
    }

    public function unprotect(string $value): string
    {
        return $this->transform($value, 'Unprotect');
    }

    private function transform(string $value, string $operation): string
    {
        if (PHP_OS_FAMILY !== 'Windows' || ! function_exists('proc_open')) {
            throw new RuntimeException('Windows protected key storage is unavailable.');
        }

        $script = 'Add-Type -AssemblyName System.Security; '
            .'$inputBytes = [Convert]::FromBase64String([Console]::In.ReadToEnd()); '
            .'$result = [Security.Cryptography.ProtectedData]::'.$operation.'($inputBytes, $null, '
            .'[Security.Cryptography.DataProtectionScope]::CurrentUser); '
            .'[Console]::Out.Write([Convert]::ToBase64String($result))';
        $process = proc_open(
            ['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            null,
            ['bypass_shell' => true],
        );

        if (! is_resource($process)) {
            throw new RuntimeException('Windows protected key storage could not start.');
        }

        fwrite($pipes[0], base64_encode($value));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $decoded = base64_decode(trim($output), true);

        if ($exitCode !== 0 || $decoded === false || $decoded === '') {
            throw new RuntimeException('Windows could not protect or unlock the backup key: '.trim($error));
        }

        return $decoded;
    }
}
