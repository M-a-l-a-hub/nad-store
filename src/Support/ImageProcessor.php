<?php

declare(strict_types=1);

namespace App\Support;

use Psr\Http\Message\UploadedFileInterface;

final class ImageProcessor
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly string $publicRoot)
    {
    }

    /**
     * Validates, stores and converts an uploaded product image to WebP (with responsive sizes when GD is available).
     */
    public function processUpload(UploadedFileInterface $file, string $subDir = 'uploads/products'): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Erreur lors de l\'envoi du fichier image.');
        }

        if (($file->getSize() ?? 0) > self::MAX_BYTES) {
            throw new \RuntimeException('L\'image dépasse la taille maximale autorisée (5 Mo).');
        }

        $stream = $file->getStream();
        $tmpPath = $stream->getMetadata('uri');
        if (!is_string($tmpPath) || !file_exists($tmpPath)) {
            $tmpPath = tempnam(sys_get_temp_dir(), 'nad_img_');
            if ($tmpPath === false) {
                throw new \RuntimeException('Impossible de créer un fichier temporaire.');
            }
            file_put_contents($tmpPath, (string) $stream);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath) ?: '';
        if (!isset(self::ALLOWED_MIME[$mime])) {
            throw new \RuntimeException('Format d\'image non supporté. Utilisez JPEG, PNG ou WebP.');
        }

        $targetDir = rtrim($this->publicRoot, '/') . '/' . trim($subDir, '/');
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $baseName = bin2hex(random_bytes(12));

        if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
            $data = file_get_contents($tmpPath);
            $img = $data !== false ? @imagecreatefromstring($data) : false;
            if ($img !== false) {
                $mainPath = $targetDir . '/' . $baseName . '.webp';
                imagewebp($img, $mainPath, 80);

                $origW = imagesx($img);
                $origH = imagesy($img);
                foreach ([400, 800, 1200] as $width) {
                    if ($origW > $width) {
                        $height = (int) round(($origH * $width) / $origW);
                        $resized = imagescale($img, $width, $height);
                        if ($resized !== false) {
                            imagewebp($resized, $targetDir . '/' . $baseName . '-' . $width . '.webp', 80);
                            imagedestroy($resized);
                        }
                    } else {
                        copy($mainPath, $targetDir . '/' . $baseName . '-' . $width . '.webp');
                    }
                }
                imagedestroy($img);
                return '/' . trim($subDir, '/') . '/' . $baseName . '.webp';
            }
        }

        // Fallback when GD is unavailable in CLI environment
        $ext = self::ALLOWED_MIME[$mime];
        $dest = $targetDir . '/' . $baseName . '.' . $ext;
        $file->moveTo($dest);
        return '/' . trim($subDir, '/') . '/' . $baseName . '.' . $ext;
    }
}
