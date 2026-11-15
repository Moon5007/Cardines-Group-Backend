<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    private const ROLES = ['customer', 'admin'];

    public function index()
    {
        return UserResource::collection(
            User::withCount('tokens')->orderBy('id')->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => ['nullable', Rule::in(self::ROLES)],
            'birthday' => 'nullable|date_format:Y-m-d|before:today',
            'gender' => 'nullable|string|max:50',
        ], [
            'birthday.date_format' => 'Please enter a valid birthday.',
        ]);

        // name, email and password are fillable (the password is hashed by the model cast)
        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        // role is set explicitly so it can never come from a mass-assigned request
        $user->role = $validated['role'] ?? 'customer';
        $user->birthday = $validated['birthday'] ?? null;
        $user->gender = $validated['gender'] ?? null;
        $user->save();

        return (new UserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function show(User $user)
    {
        return new UserResource($user->loadCount('tokens'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'role' => ['nullable', Rule::in(self::ROLES)],
            'birthday' => 'nullable|date_format:Y-m-d|before:today',
            'gender' => 'nullable|string|max:50',
        ], [
            'birthday.date_format' => 'Please enter a valid birthday.',
        ]);

        $role = $validated['role'] ?? $user->role;

        // Don't let an admin remove their own admin access
        if ($user->id === $request->user()->id && $role !== 'admin') {
            throw ValidationException::withMessages([
                'role' => 'You cannot remove your own admin role.',
            ]);
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->role = $role;

        // Only change the password when a new one was typed
        if (! empty($validated['password'])) {
            $user->password = $validated['password'];
        }

        if (array_key_exists('birthday', $validated)) {
            $user->birthday = $validated['birthday'];
        }

        if (array_key_exists('gender', $validated)) {
            $user->gender = $validated['gender'];
        }

        $user->save();

        return new UserResource($user->loadCount('tokens'));
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        $user->delete();

        return response()->json([
            'message' => 'User deleted successfully'
        ]);
    }
}