<?php

use App\Mcp\Servers\StoreServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Route::middleware('throttle:20,1')->group(function (): void {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp/store', StoreServer::class)->middleware('auth:api');
