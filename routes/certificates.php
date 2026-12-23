<?php

/*
|--------------------------------------------------------------------------
| Certificates
|--------------------------------------------------------------------------
|
| Owned by the certificate module. Kept in its own file rather than in web.php
| so that concurrent work on separate modules cannot clobber a shared file.
|
| Generated PDFs live outside the web root; every read goes through an
| authenticated endpoint that re-checks per-office ownership.
*/

use Illuminate\Support\Facades\Route;
