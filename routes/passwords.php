<?php

/*
|--------------------------------------------------------------------------
| Password management
|--------------------------------------------------------------------------
|
| Owned by the password module. Kept in its own file rather than in web.php so
| that concurrent work on separate modules cannot clobber a shared file.
|
| These are the ONLY routes permitted to write to `users_cscncr`. Self-service
| registration and account deletion stay disabled — see config/fortify.php.
*/

use Illuminate\Support\Facades\Route;
