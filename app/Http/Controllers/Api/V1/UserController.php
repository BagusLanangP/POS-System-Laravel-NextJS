<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\IndexUserRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Tidak ada endpoint DELETE: user dinonaktifkan lewat is_active,
 * karena shift, transaksi, dan audit tetap merujuk ke user tersebut.
 */
class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(IndexUserRequest $request): JsonResponse
    {
        $paginator = $this->users->paginate(
            $this->perPage($request),
            $request->filled('outlet_id') ? $request->integer('outlet_id') : null,
        );

        return ApiResponse::success(UserResource::collection($paginator->items()), paginator: $paginator);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->users->create($request->toData(), $request->user());

        return ApiResponse::success(new UserResource($user), 'User dibuat.', status: 201);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return ApiResponse::success(new UserResource($user->load('outlet')));
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $user = $this->users->update($user, $request->toData(), $request->user());

        return ApiResponse::success(new UserResource($user), 'User diperbarui.');
    }
}
