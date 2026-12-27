<?php

namespace App\Http\Controllers;

use App\Config\FeedConfigStore;
use App\Config\Opml;
use App\Config\RssConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

final class OpmlController extends Controller
{
    public function __construct(private FeedConfigStore $store, private Opml $opml)
    {
    }

    public function export(): Response
    {
        return response($this->opml->export($this->store->read()), 200, [
            'Content-Type' => 'text/x-opml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rss-plus.opml"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function upload(Request $request): array
    {
        $file = $request->validate(['file' => 'required|file|max:1024'])['file'];
        $data = $file->get();
        try {
            $rows = $this->opml->parse($data);
        } catch (UnexpectedValueException $error) {
            throw ValidationException::withMessages(['file' => $error->getMessage()]);
        }

        // Bind selection indices to the exact preview without persisting private uploads.
        return [$rows, hash_hmac('sha256', "opml\0" . $data, config('app.key'))];
    }

    private function markExisting(array &$rows, RssConfig $config): void
    {
        $existing = array_fill_keys(array_map(Opml::key(...), $config->getFeedUrls()), true);
        foreach ($rows as &$row) {
            if ($row['status'] === 'ready' && isset($existing[Opml::key($row['url'])])) {
                $row['status'] = 'existing';
            }
        }
    }

    public function preview(Request $request): JsonResponse
    {
        [$rows, $token] = $this->upload($request);
        $this->markExisting($rows, $this->store->read());
        return response()->json(compact('rows', 'token'));
    }

    public function import(Request $request): JsonResponse
    {
        [$rows, $token] = $this->upload($request);
        $data = $request->validate([
            'token' => 'required|string|size:64',
            'selected' => 'required|array|list|max:' . Opml::LIMIT,
        ]);
        if (!hash_equals($token, $data['token'])) {
            throw ValidationException::withMessages(['file' => 'The file changed. Preview it again.']);
        }
        foreach ($data['selected'] as $id) {
            if (!is_string($id) || !ctype_digit($id) || !isset($rows[$id])) {
                throw ValidationException::withMessages(['selected' => 'Invalid selection.']);
            }
        }
        $selected = array_fill_keys($data['selected'], true);
        $this->store->modify(function (string $contents) use (&$rows, $selected): string {
            $current = new RssConfig();
            $current->parseFromString($contents);
            $this->markExisting($rows, $current);
            $new = new RssConfig();
            foreach ($rows as &$row) {
                if ($row['status'] !== 'ready') {
                    continue;
                }
                if (!isset($selected[$row['id']])) {
                    $row['status'] = 'skipped';
                    continue;
                }
                $new->addFeed($row['url'], $row['name'], $row['tags'], $row['color'], $row['hidden']);
                $row['status'] = 'imported';
            }
            if (!$new->getFeedUrls()) {
                return $contents;
            }
            $separator = $contents === '' || str_ends_with($contents, "\n") ? '' : "\n";
            return $contents . $separator . $new->toString() . "\n";
        });

        return response()->json(compact('rows'));
    }
}
