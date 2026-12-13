<?php

declare(strict_types=1);

namespace App\Support;

final class RateLimiter
{
    public function __construct(private readonly string $storageDir)
    {
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0775, true);
        }
    }

    public function allow(string $bucket, string $key, int $maxAttempts, int $windowSeconds): bool
    {
        $hash = hash('sha256', $bucket . ':' . $key);
        $file = rtrim($this->storageDir, '/') . '/rl_' . $hash . '.json';
        $now = time();

        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            // Fail closed: a storage failure must never silently disable brute-force protection.
            return false;
        }

        try {
            flock($fp, LOCK_EX);
            $raw = stream_get_contents($fp);
            $timestamps = $raw ? json_decode($raw, true) : [];
            if (!is_array($timestamps)) {
                $timestamps = [];
            }

            $cutoff = $now - $windowSeconds;
            $timestamps = array_values(array_filter(
                $timestamps,
                static fn (mixed $ts): bool => is_int($ts) && $ts > $cutoff
            ));

            if (count($timestamps) >= $maxAttempts) {
                return false;
            }

            $timestamps[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($timestamps));
            fflush($fp);
            return true;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
