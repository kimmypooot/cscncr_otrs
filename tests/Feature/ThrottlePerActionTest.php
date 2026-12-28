<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ThrottlePerActionTest extends TestCase
{
    public function test_each_action_has_its_own_count_unless_it_names_a_shared_one(): void
    {
        foreach (['one' => '2,5', 'two' => '2,5', 'three' => '2,5,together', 'four' => '2,5,together'] as $name => $limit) {
            Route::get("limit-test/{$name}", fn () => 'ok')->middleware("throttle:{$limit}")->name("limit-test.{$name}");
        }
        Route::getRoutes()->refreshNameLookups();
        $status = fn (string $name): int => $this->get("limit-test/{$name}")->getStatusCode();

        $this->assertSame([200, 200, 429], [$status('one'), $status('one'), $status('one')]);
        $this->assertSame(200, $status('two'));
        $this->assertSame([200, 200, 429], [$status('three'), $status('four'), $status('three')]);
    }

    public function test_the_forms_that_test_the_passphrase_share_a_count(): void
    {
        foreach (['store', 'lookup', 'upload'] as $form) {
            $this->assertStringContainsString(',document-intake', implode(' ', Route::getRoutes()->getByName("document-submission.{$form}")->gatherMiddleware()));
        }
    }
}
