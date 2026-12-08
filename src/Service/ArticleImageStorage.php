<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ArticleImageStorage
{
    private const MAX_FILE_SIZE = 8 * 1024 * 1024;
    private const EXTENSIONS_BY_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly string $directory)
    {
    }

    public function store(UploadedFile $file): string
    {
        if (!$file->isValid()) {
            throw new \InvalidArgumentException('The image upload did not complete correctly.');
        }
        $size = $file->getSize();
        if ($size === false || $size === null || $size <= 0 || $size > self::MAX_FILE_SIZE) {
            throw new \InvalidArgumentException('The image must be smaller than 8 MB.');
        }
        $extension = self::EXTENSIONS_BY_MIME[$file->getMimeType()] ?? null;
        if ($extension === null || @getimagesize($file->getPathname()) === false) {
            throw new \InvalidArgumentException('Use a JPEG, PNG, GIF or WebP image.');
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('The image directory could not be created.');
        }
        $filename = bin2hex(random_bytes(12)).'.'.$extension;
        try {
            $file->move($this->directory, $filename);
        } catch (\Throwable $exception) {
            throw new \RuntimeException('The image could not be uploaded.', previous: $exception);
        }

        return $filename;
    }
}
