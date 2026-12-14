<?php
namespace App\Http\Middleware;
use Closure;
class RoleMiddleware
{
    public function handle($request, Closure $next, ...$roles)
    {
        $user=$request->user();
        if(!$user) return $request->expectsJson()?response()->json(['message'=>'Silakan masuk.'],401):redirect('/cafe/guest/login');
        abort_unless($user->is_active&&in_array($user->role->nama,$roles,true),403);
        return $next($request);
    }
}
