<?php

namespace App\Http\Controllers;

use App\Config\ConfiguredFeedProvider;
use App\Models\Reader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrganizationController
{
    private const LAYOUT = 'in:card,grid,list,compact';

    public function preferences(Request $request, ConfiguredFeedProvider $provider): JsonResponse
    {
        $changes = $request->validate([
            'layout' => self::LAYOUT,
            'theme' => 'in:system,light,dark',
            'readingWidth' => 'in:narrow,standard,wide',
            'readingFont' => 'in:sans,serif',
            'markOnOpen' => 'boolean',
            'shortcuts' => 'boolean',
            'size' => 'in:small,normal,large',
            'density' => 'in:comfortable,dense',
            'order' => 'in:newest,oldest',
            'timezone' => 'string|timezone:all_with_bc',
            'thumbnails' => 'boolean',
            'sidebar' => 'boolean',
            'feed' => 'integer|required_with:override',
            'override' => 'nullable|'.self::LAYOUT,
        ]);
        abort_unless($changes, 422);
        foreach (['thumbnails', 'sidebar', 'markOnOpen', 'shortcuts'] as $flag) {
            if (isset($changes[$flag])) {
                $changes[$flag] = (bool) $changes[$flag];
            }
        }
        if (isset($changes['feed'])) {
            abort_unless(array_key_exists('override', $changes) && $provider->getById((int) $changes['feed']), 422);
        }

        return $this->write($request, function (Reader $reader) use ($changes) {
            $prefs = $reader->preferences ?? [];
            if (isset($changes['feed'])) {
                if (isset($changes['override'])) {
                    $prefs['layouts'][$changes['feed']] = $changes['override'];
                } else {
                    unset($prefs['layouts'][$changes['feed']]);
                }
            }
            unset($changes['feed'], $changes['override']);
            $reader->preferences = $changes + $prefs;
        });
    }

    public function folders(Request $request, ConfiguredFeedProvider $provider, ?string $id = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ($id ? 'sometimes|' : '').'required|string|max:80',
            'collapsed' => 'boolean',
            'layout' => 'nullable|'.self::LAYOUT,
            'feeds' => 'array|list|max:5000',
            'feeds.*' => 'integer|min:1|distinct',
            'move' => 'in:up,down',
        ]);
        if (isset($data['feeds'])) {
            abort_if(array_diff($data['feeds'], $provider->getAll()->getFeedIds()), 422);
        }

        return $this->write($request, function (Reader $reader) use ($request, $id, $data) {
            $folders = DB::table('reader_folders')->where('reader_id', $reader->getKey());
            $folder = $id ? (clone $folders)->where('id', $id)->first() : null;
            abort_if($id !== null && !$folder, 404);
            if ($request->isMethod('delete')) {
                $folders->where('id', $id)->delete();
                return;
            }
            if (isset($data['name'])) {
                abort_if((clone $folders)->where('name', $data['name'])->where('id', '!=', $id ?? 0)->exists(),
                    422, 'Choose a different folder name.');
            }
            $fields = array_intersect_key($data, array_flip(['name', 'collapsed', 'layout']));
            if (!$folder) {
                $id = DB::table('reader_folders')->insertGetId($fields + [
                    'reader_id' => $reader->getKey(), 'position' => 1 + $folders->max('position'),
                ]);
            } else {
                if (isset($data['move'])) {
                    $up = $data['move'] === 'up';
                    $next = (clone $folders)->where('position', $up ? '<' : '>', $folder->position)
                        ->orderBy('position', $up ? 'desc' : 'asc')->first();
                    if ($next) {
                        (clone $folders)->where('id', $next->id)->update(['position' => $folder->position]);
                        $fields['position'] = $next->position;
                    }
                }
                if ($fields) {
                    $folders->where('id', $id)->update($fields);
                }
            }
            if (isset($data['feeds'])) {
                $members = DB::table('reader_folder_feeds')->where('folder_id', $id);
                $existing = $members->pluck('feed_id')->all();
                $members->whereIntegerInRaw('feed_id', array_diff($existing, $data['feeds']))->delete();
                foreach (array_chunk(array_diff($data['feeds'], $existing), 400) as $batch) {
                    DB::table('reader_folder_feeds')->insert(array_map(fn ($feed) => [
                        'folder_id' => $id, 'feed_id' => $feed,
                    ], $batch));
                }
            }
        });
    }

    private function write(Request $request, callable $change): JsonResponse
    {
        return DB::transaction(function () use ($request, $change) {
            $id = $request->user('reader')->getKey();
            Reader::query()->whereKey($id)->increment('library_version');
            $reader = Reader::query()->findOrFail($id);
            $change($reader);
            $reader->save();
            return response()->json(['version' => $reader->library_version]);
        }, 5);
    }
}
