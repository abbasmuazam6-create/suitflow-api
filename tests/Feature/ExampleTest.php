<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_root_url_sends_visitors_to_the_platform_dashboard(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }
}
