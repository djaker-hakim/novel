<?php
namespace Novel\Core;

class Media
{
    public const IMAGE_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];

    public static function dir(): string
    {
        return PUBLIC_DIR . '/media';
    }

    public static function ensureDir(): string
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    /** @return array<int,array{name:string,path:string,url:string,size:int,mtime:int,width:int|null,height:int|null,mime:string}> */
    public static function all(): array
    {
        $dir = self::ensureDir();
        $items = [];
        foreach (scandir($dir) ?: [] as $file) {
            if ($file === '.' || $file === '..' || $file === '.gitkeep') {
                continue;
            }
            $full = $dir . '/' . $file;
            if (!is_file($full)) {
                continue;
            }
            $mime = (string) (@mime_content_type($full) ?: '');
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && !isset(self::IMAGE_TYPES[$mime])) {
                continue;
            }
            $info = @getimagesize($full);
            $items[] = [
                'name'   => $file,
                'path'   => 'media/' . $file,
                'url'    => url('media/' . $file),
                'size'   => (int) (@filesize($full) ?: 0),
                'mtime'  => (int) (@filemtime($full) ?: 0),
                'width'  => $info ? (int) $info[0] : null,
                'height' => $info ? (int) $info[1] : null,
                'mime'   => $mime,
            ];
        }
        usort($items, fn($a, $b) => ($b['mtime'] <=> $a['mtime']) ?: strcasecmp($a['name'], $b['name']));
        return $items;
    }

    /** @param array<string,mixed> $file $_FILES entry */
    public static function upload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new HttpException(422, 'Upload failed');
        }
        if ((int) ($file['size'] ?? 0) > (int) config('upload_max')) {
            throw new HttpException(422, 'The file is too big');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $ext = self::IMAGE_TYPES[$mime] ?? null;
        if (!$ext) {
            throw new HttpException(422, 'Only JPG, PNG, GIF or WebP images');
        }

        $original = (string) ($file['name'] ?? ('image.' . $ext));
        $name = self::safeFilename($original, $ext);
        $dir = self::ensureDir();
        $name = self::uniqueName($dir, $name);
        $dest = $dir . '/' . $name;

        self::storeResized($tmp, $dest, $ext);
        @chmod($dest, 0644);

        $info = @getimagesize($dest);
        return [
            'name'   => $name,
            'path'   => 'media/' . $name,
            'url'    => url('media/' . $name),
            'size'   => (int) (@filesize($dest) ?: 0),
            'mtime'  => (int) (@filemtime($dest) ?: 0),
            'width'  => $info ? (int) $info[0] : null,
            'height' => $info ? (int) $info[1] : null,
            'mime'   => $mime,
        ];
    }

    public static function delete(string $name): void
    {
        $name = self::sanitizeName($name);
        $full = self::resolve($name);
        if (!@unlink($full)) {
            throw new HttpException(500, 'Could not delete file');
        }
    }

    /** @return array{name:string,path:string,url:string,size:int,mtime:int,width:int|null,height:int|null,mime:string} */
    public static function rename(string $oldName, string $newName): array
    {
        $oldName = self::sanitizeName($oldName);
        $oldFull = self::resolve($oldName);

        $ext = strtolower(pathinfo($oldName, PATHINFO_EXTENSION));
        $newBase = self::sanitizeName($newName);
        if ($newBase === '') {
            throw new HttpException(422, 'A new file name is required');
        }

        // Allow entering name with or without extension; always keep original extension.
        $newExt = strtolower(pathinfo($newBase, PATHINFO_EXTENSION));
        if ($newExt !== '') {
            if ($newExt !== $ext) {
                throw new HttpException(422, 'File extension cannot be changed');
            }
            $newBase = pathinfo($newBase, PATHINFO_FILENAME);
        }

        $newFile = self::safeFilename($newBase, $ext);
        if ($newFile === $oldName) {
            return self::item($oldFull, $oldName);
        }

        $dir = self::dir();
        $target = $dir . '/' . $newFile;
        if (is_file($target)) {
            throw new HttpException(422, 'A file with that name already exists');
        }

        if (!@rename($oldFull, $target)) {
            throw new HttpException(500, 'Could not rename file');
        }
        @chmod($target, 0644);

        return self::item($target, $newFile);
    }

    private static function resolve(string $name): string
    {
        if ($name === '') {
            throw new HttpException(422, 'Invalid file name');
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            throw new HttpException(422, 'Invalid file type');
        }
        $full = self::dir() . '/' . $name;
        if (!is_file($full)) {
            throw new HttpException(404, 'File not found');
        }
        return $full;
    }

    /** @return array{name:string,path:string,url:string,size:int,mtime:int,width:int|null,height:int|null,mime:string} */
    private static function item(string $full, string $name): array
    {
        $info = @getimagesize($full);
        return [
            'name'   => $name,
            'path'   => 'media/' . $name,
            'url'    => url('media/' . $name),
            'size'   => (int) (@filesize($full) ?: 0),
            'mtime'  => (int) (@filemtime($full) ?: 0),
            'width'  => $info ? (int) $info[0] : null,
            'height' => $info ? (int) $info[1] : null,
            'mime'   => (string) (@mime_content_type($full) ?: ''),
        ];
    }

    public static function sanitizeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';
        if ($name === '' || $name === '.' || $name === '..' || $name === '.gitkeep') {
            return '';
        }
        return $name;
    }

    private static function safeFilename(string $original, string $ext): string
    {
        $base = pathinfo(str_replace('\\', '/', $original), PATHINFO_FILENAME);
        $base = preg_replace('/[\x00-\x1F\x7F]+/', '', $base) ?? '';
        $base = preg_replace('/[^\pL\pN._ -]+/u', '-', $base) ?? '';
        $base = preg_replace('/[ _-]+/', '-', $base) ?? '';
        $base = trim($base, '-. ');
        if ($base === '') {
            $base = 'image';
        }
        $base = mb_substr($base, 0, 120);
        return $base . '.' . $ext;
    }

    private static function uniqueName(string $dir, string $name): string
    {
        $path = $dir . '/' . $name;
        if (!is_file($path)) {
            return $name;
        }
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $base = pathinfo($name, PATHINFO_FILENAME);
        $i = 1;
        do {
            $candidate = $base . '-' . $i . '.' . $ext;
            $path = $dir . '/' . $candidate;
            $i++;
        } while (is_file($path) && $i < 10000);
        return $candidate;
    }

    private static function storeResized(string $tmp, string $dest, string $ext): void
    {
        $info = @getimagesize($tmp);
        $maxW = (int) config('upload_width', 2000);

        if (function_exists('imagecreatefromstring') && $info && $info[0] > $maxW) {
            $src = imagecreatefromstring((string) file_get_contents($tmp));
            if (!$src) {
                if (!move_uploaded_file($tmp, $dest) && !@copy($tmp, $dest)) {
                    throw new HttpException(500, 'Could not store the file');
                }
                return;
            }
            $w = $maxW;
            $h = (int) round($info[1] * $w / $info[0]);
            $dst = imagecreatetruecolor($w, $h);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
            match ($ext) {
                'jpg' => imagejpeg($dst, $dest, 85),
                'png' => imagepng($dst, $dest),
                'gif' => imagegif($dst, $dest),
                'webp' => imagewebp($dst, $dest, 85),
            };
            imagedestroy($src);
            imagedestroy($dst);
            return;
        }

        if (!@move_uploaded_file($tmp, $dest) && !@copy($tmp, $dest)) {
            throw new HttpException(500, 'Could not store the file (check the media folder)');
        }
    }
}
