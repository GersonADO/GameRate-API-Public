<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexProfileReviewsRequest;
use App\Http\Resources\ProfileReviewResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProfileReviewController extends Controller
{
    public function index(IndexProfileReviewsRequest $request): AnonymousResourceCollection
    {
        $reviews = $request->user()->reviews()
            ->with(['user:id,name,avatar', 'game:id,name,cover_image'])
            ->latest()
            ->orderByDesc('id')
            ->paginate(15);

        return ProfileReviewResource::collection($reviews);
    }
}
