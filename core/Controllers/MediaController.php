<?php
namespace Novel\Controllers;

use Novel\Core\HttpException;
use Novel\Core\Media;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\View;

class MediaController
{
    public function index(Request $r): Response
    {
        return new Response(View::core('media_editor', [
            'title' => 'Media',
            'bodyClass' => 'admin media',
            'items' => Media::all(),
        ]));
    }

    public function list(Request $r): Response
    {
        return Response::json(['items' => Media::all()]);
    }

    public function upload(Request $r): Response
    {
        $uploads = $this->filesFromRequest($r);
        if (!$uploads) {
            throw new HttpException(422, 'No files uploaded');
        }

        $items = [];
        $errors = [];
        foreach ($uploads as $file) {
            try {
                $items[] = Media::upload($file);
            } catch (\Throwable $e) {
                $name = is_array($file) ? (string) ($file['name'] ?? 'file') : 'file';
                $errors[] = $name . ': ' . $e->getMessage();
            }
        }

        return Response::json([
            'ok' => count($errors) === 0,
            'items' => $items,
            'errors' => $errors,
            'error' => $errors ? implode("\n", $errors) : null,
        ]);
    }

    public function delete(Request $r): Response
    {
        $names = $r->input('names', []);
        if (is_string($names)) {
            $names = [$names];
        }
        if (!is_array($names) || !$names) {
            $single = trim((string) $r->input('name', ''));
            if ($single !== '') {
                $names = [$single];
            }
        }
        if (!is_array($names) || !$names) {
            throw new HttpException(422, 'No files selected');
        }

        $deleted = [];
        $errors = [];
        foreach ($names as $name) {
            $name = (string) $name;
            try {
                Media::delete($name);
                $deleted[] = Media::sanitizeName($name);
            } catch (\Throwable $e) {
                $errors[] = $name . ': ' . $e->getMessage();
            }
        }

        return Response::json([
            'ok' => count($errors) === 0,
            'deleted' => $deleted,
            'errors' => $errors,
            'error' => $errors ? implode("\n", $errors) : null,
        ]);
    }

    public function rename(Request $r): Response
    {
        $name = trim((string) $r->input('name', ''));
        $newName = trim((string) $r->input('new_name', ''));
        if ($name === '' || $newName === '') {
            throw new HttpException(422, 'File name and new name are required');
        }

        $item = Media::rename($name, $newName);
        return Response::json(['ok' => true, 'item' => $item, 'old_name' => Media::sanitizeName($name)]);
    }

    /** @return array<int,array<string,mixed>> */
    private function filesFromRequest(Request $r): array
    {
        $files = $r->files;
        if (isset($files['files'])) {
            return $this->normalizeFiles($files['files']);
        }
        if (isset($files['file'])) {
            $entry = $files['file'];
            if (is_array($entry) && isset($entry['name']) && is_array($entry['name'])) {
                return $this->normalizeFiles($entry);
            }
            if (is_array($entry) && isset($entry['tmp_name'])) {
                return [$entry];
            }
        }
        // fallback: first file entry
        foreach ($files as $entry) {
            if (is_array($entry) && isset($entry['tmp_name'])) {
                if (is_array($entry['tmp_name'])) {
                    return $this->normalizeFiles($entry);
                }
                return [$entry];
            }
        }
        return [];
    }

    /** @return array<int,array<string,mixed>> */
    private function normalizeFiles(array $entry): array
    {
        if (isset($entry['name']) && is_array($entry['name'])) {
            $out = [];
            foreach ($entry['name'] as $i => $name) {
                $out[] = [
                    'name' => $name,
                    'type' => $entry['type'][$i] ?? '',
                    'tmp_name' => $entry['tmp_name'][$i] ?? '',
                    'error' => $entry['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $entry['size'][$i] ?? 0,
                ];
            }
            return $out;
        }
        // already list of file arrays?
        $out = [];
        foreach ($entry as $item) {
            if (is_array($item) && isset($item['tmp_name'])) {
                $out[] = $item;
            }
        }
        return $out;
    }
}
