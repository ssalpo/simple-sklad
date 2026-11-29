<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogUserActivity
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $response = $next($request);
        $user ??= $request->user();

        if ($user) {
            $logger = activity('http')->causedBy($user)->withProperties([
                'user_name' => $user->name,
                'method' => $request->method(),
                'route_name' => $request->route()?->getName(),
                'path' => mb_substr('/'.$request->path(), 0, 255),
                'status' => $response->getStatusCode(),
            ]);
            foreach ($request->route()?->parameters() ?? [] as $parameter) {
                if ($parameter instanceof Model) {
                    $logger->performedOn($parameter);
                    break;
                }
            }
            $logger->log($request->route()?->getName() ?? 'http.request');
        }

        return $response;
    }
}
