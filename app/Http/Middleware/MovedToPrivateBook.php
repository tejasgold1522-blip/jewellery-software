<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Custom design orders are kept in the private book only. Old links and bookmarks to the main
 * screens open the same page there, after its password; nothing can be changed from the main screens.
 */
class MovedToPrivateBook
{
    public function handle(Request $request, Closure $next): Response
    {
        return $request->isMethod('GET')
            ? redirect()->route('nongst.' . $request->route()->getName(), $request->route()->parameters() + $request->query())
            : redirect()->route('nongst.orders.index');
    }
}
