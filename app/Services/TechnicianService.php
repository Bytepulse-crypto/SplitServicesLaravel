<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\Ids;
use App\Support\Input;
use App\Support\Pagination;
use App\Support\Presenters;
use App\Support\QueryParams;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TechnicianService
{
    public function list(Request $request): array
    {
        [$page, $limit] = QueryParams::pageLimit($request, 20, null);

        $query = User::query()->where('role', 'TECHNICIAN');

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        $active = $request->query('active');
        if ($active === 'true' || $active === '1') {
            $query->where('is_active', true);
        } elseif ($active === 'false' || $active === '0') {
            $query->where('is_active', false);
        }

        $total = (clone $query)->count();
        $items = $query
            ->withCount('openJobs')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, $limit)
            ->get()
            ->map(fn (User $user) => Presenters::technicianList($user))
            ->values()
            ->all();

        return [
            'items' => $items,
            'pagination' => Pagination::make($page, $limit, $total),
        ];
    }

    public function show(mixed $id): array
    {
        return Presenters::technicianDetail($this->loadDetail($this->find($id)));
    }

    public function create(Request $request): array
    {
        $name = $request->input('name');
        $email = $request->input('email');
        $password = $request->input('password');

        if (! is_string($name) || trim($name) === ''
            || ! is_string($email) || trim($email) === ''
            || ! is_string($password) || $password === '') {
            throw new ApiException('name, email, and password are required', 400);
        }

        $email = strtolower(trim($email));

        if (User::query()->where('email', $email)->exists()) {
            throw new ApiException('Email already in use', 409);
        }

        $phone = null;
        if (Input::has($request, 'phone')) {
            $rawPhone = $request->input('phone');
            if ($rawPhone !== null && $rawPhone !== '') {
                $phone = is_string($rawPhone) ? $rawPhone : (is_scalar($rawPhone) ? (string) $rawPhone : null);
            }
        }

        try {
            $user = User::query()->create([
                'role' => 'TECHNICIAN',
                'name' => trim($name),
                'phone' => $phone,
                'email' => $email,
                'password' => Hash::make($password),
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('Email already in use', 409);
        }

        return Presenters::technicianDetail($this->loadDetail($user));
    }

    public function update(Request $request, mixed $id): array
    {
        $user = $this->find($id);

        if (Input::has($request, 'name')) {
            $name = $request->input('name');
            $user->name = trim(is_string($name) ? $name : (string) ($name ?? ''));
        }

        if (Input::has($request, 'phone')) {
            $phone = $request->input('phone');
            if ($phone === null) {
                $user->phone = null;
            } elseif (is_string($phone)) {
                $user->phone = $phone;
            } else {
                $user->phone = is_scalar($phone) ? (string) $phone : null;
            }
        }

        if (Input::has($request, 'email')) {
            $email = strtolower(trim((string) ($request->input('email') ?? '')));
            if ($email !== $user->email) {
                $taken = User::query()
                    ->where('email', $email)
                    ->where('id', '!=', $user->id)
                    ->exists();
                if ($taken) {
                    throw new ApiException('Email already in use', 409);
                }
                $user->email = $email;
            }
        }

        if (Input::has($request, 'password')) {
            $password = $request->input('password');
            if (is_string($password) && $password !== '') {
                $user->password = Hash::make($password);
            }
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('Email already in use', 409);
        }

        return Presenters::technicianDetail($this->loadDetail($user));
    }

    public function setStatus(Request $request, mixed $id): array
    {
        if (! Input::has($request, 'isActive') || ! is_bool($request->input('isActive'))) {
            throw new ApiException('isActive boolean is required', 400);
        }

        $user = $this->find($id);
        $user->is_active = $request->input('isActive');
        $user->save();

        return [
            'message' => $user->is_active ? 'Technician activated' : 'Technician deactivated',
            'data' => Presenters::technicianDetail($this->loadDetail($user)),
        ];
    }

    private function find(mixed $id): User
    {
        $userId = Ids::positive($id);
        $user = $userId === null
            ? null
            : User::query()->where('role', 'TECHNICIAN')->find($userId);

        if (! $user) {
            throw new ApiException('Technician not found', 404);
        }

        return $user;
    }

    private function loadDetail(User $user): User
    {
        $user->load(['openJobs' => function ($query) {
            $query->orderByDesc('assigned_at')->orderByDesc('id');
        }]);

        return $user;
    }
}
