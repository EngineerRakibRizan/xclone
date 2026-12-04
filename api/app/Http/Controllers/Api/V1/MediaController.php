<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A member attaching their own picture to a post they are about to write. */
class MediaController extends Controller
{
    private const MAX_KB = 8192;

    public function store(Request $request): JsonResponse
    {
        abort_unless(config('xclone.media_enabled'), 404);

        $request->validate([
            'file' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:'.self::MAX_KB],
        ], [
            'file.image' => 'That file is not a picture.',
            'file.max' => 'Pictures can be up to 8 MB.',
        ]);

        $file = $request->file('file');
        [$width, $height] = @getimagesize($file->getRealPath()) ?: [0, 0];

        $path = 'media/uploads/'.Str::random(2).'/'.Str::uuid()->toString().'.'.$file->extension();
        Storage::disk('public')->put($path, $file->get(), 'public');

        $media = Media::create([
            'kind' => 'image',
            'source' => 'upload',
            'source_ref' => Str::uuid()->toString(),
            'path' => $path,
            'width' => (int) $width,
            'height' => (int) $height,
            'alt' => null,
        ]);

        return response()->json(['data' => $media->toCard() + ['id' => $media->id]], 201);
    }
}
