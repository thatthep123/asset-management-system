<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RememberListPage
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $pages = [
            'assets.index' => ['assets', ['search', 'category_id', 'status', 'page']],
            'categories.index' => ['categories', ['page']],
            'admin.users.index' => ['users', ['search', 'role', 'page']],
            'admin.borrows.index' => ['borrows', ['status', 'page']],
            'borrows.my' => ['my_borrows', ['page']],
        ];
        $name = $request->route()?->getName();
        if ($request->isMethod('GET') && $response->getStatusCode() === 200 && isset($pages[$name])) {
            [$key, $queryFields] = $pages[$name];
            $request->session()->put('bookmarks.'.$key, route($name, array_merge($request->route()->parameters(), $request->only($queryFields))));
        }

        return $response;
    }
}
