<?php

use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if (!session()->has('tenant_id') || !session()->has('user_id')) {
        return redirect('/login');
    }

    $tenant = Tenant::find(session('tenant_id'));
    if (!$tenant || $tenant->status === 'suspended') {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login')->withErrors([
            'tenant_id' => 'This SaaS tenant context is inactive or suspended.',
        ]);
    }

    return view('welcome');
});

Route::get('/saas-admin', function () {
    if (session('admin_logged_in') !== true) {
        return redirect('/saas-admin/login');
    }
    return view('admin');
});

Route::get('/login', function () {
    if (session()->has('tenant_id') && session()->has('user_id')) {
        return redirect('/');
    }
    return view('auth.login');
})->name('login');

Route::post('/login', function (Request $request) {
    $validated = $request->validate([
        'tenant_id' => 'required|string|max:50',
        'username' => 'required|string|max:50',
        'password' => 'required|string|max:128',
    ]);

    $tenant = Tenant::find($validated['tenant_id']);
    $user = TenantUser::withoutGlobalScope(TenantScope::class)
        ->where('tenant_id', $validated['tenant_id'])
        ->where('username', $validated['username'])
        ->first();

    if (!$tenant || !$user || !Hash::check($validated['password'], $user->password)) {
        return back()
            ->withErrors(['password' => 'Invalid tenant ID, username, or password.'])
            ->withInput($request->except('password'));
    }

    if ($tenant->status === 'suspended') {
        return back()
            ->withErrors(['tenant_id' => 'This SaaS tenant context has been suspended by administration.'])
            ->withInput($request->except('password'));
    }

    $request->session()->regenerate();

    session([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'username' => $user->username,
        'user_name' => $user->name,
        'user_role' => $user->role,
    ]);

    return redirect('/');
})->middleware('throttle:login');

Route::post('/logout', function (Request $request) {
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect('/login');
});

// SaaS Admin login routes
Route::get('/saas-admin/login', function () {
    if (session('admin_logged_in') === true) {
        return redirect('/saas-admin');
    }
    return view('auth.admin-login');
});

Route::post('/saas-admin/login', function (Request $request) {
    $validated = $request->validate([
        'username' => 'required|string|max:50',
        'password' => 'required|string|max:128',
    ]);

    $expectedUsername = (string) config('auth.admin.username', 'admin');
    $expectedHash = (string) config('auth.admin.password_hash', '');

    if ($expectedHash !== ''
        && hash_equals($expectedUsername, $validated['username'])
        && Hash::check($validated['password'], $expectedHash)) {
        $request->session()->regenerate();
        session(['admin_logged_in' => true]);
        return redirect('/saas-admin');
    }

    return back()
        ->withErrors(['username' => 'Invalid administrator credentials.'])
        ->withInput($request->except('password'));
})->middleware('throttle:login');

Route::post('/saas-admin/logout', function (Request $request) {
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect('/saas-admin/login');
});
