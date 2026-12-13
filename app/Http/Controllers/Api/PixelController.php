<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePixelRequest;
use App\Http\Requests\UpdatePixelRequest;
use App\Http\Resources\PixelResource;
use App\Models\Pixel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PixelController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return PixelResource::collection(
            $request->user()->pixels()->latest()->paginate(15)
        );
    }

    public function store(StorePixelRequest $request): PixelResource
    {
        return new PixelResource(
            $request->user()->pixels()->create($request->validated())
        );
    }

    public function show(Request $request, Pixel $pixel): PixelResource
    {
        $this->ensureOwner($request, $pixel);

        return new PixelResource($pixel);
    }

    public function update(UpdatePixelRequest $request, Pixel $pixel): PixelResource
    {
        $this->ensureOwner($request, $pixel);
        $pixel->update($request->validated());

        return new PixelResource($pixel);
    }

    public function destroy(Request $request, Pixel $pixel): Response
    {
        $this->ensureOwner($request, $pixel);
        $pixel->delete();

        return response()->noContent();
    }

    private function ensureOwner(Request $request, Pixel $pixel): void
    {
        abort_unless($pixel->user_id === $request->user()->id, 404);
    }
}
