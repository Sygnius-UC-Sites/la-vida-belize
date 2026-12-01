<?php

namespace App\Http\Middleware;

use App\Models\Cms;
use Closure;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RespectCmsPublication
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (!$request->is('admin', 'admin/*') && $request->isMethod('GET')) {
            $view = $response->original ?? null;
            if ($view instanceof View) {
                $viewData = $view->getData();
                $page = $viewData['cms'] ?? $viewData['data'] ?? null;
                if ($page instanceof Cms && $page->exists && $page->publish !== 'published') {
                    abort(404);
                }
            }
        }
        return $response;
    }
}
