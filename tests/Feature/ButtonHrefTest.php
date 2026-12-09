<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ButtonHrefTest extends TestCase
{
    public function test_href_dengan_banyak_parameter_tidak_di_encode_dua_kali(): void
    {
        $html = Blade::render(
            '<x-ui.button href="{{ $u }}">X</x-ui.button>',
            ['u' => '/e?month=2026-11&branch_id=1&format=pdf']
        );

        $this->assertStringContainsString('href="/e?month=2026-11&amp;branch_id=1&amp;format=pdf"', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function test_href_tetap_aman_dari_kutip(): void
    {
        $html = Blade::render('<x-ui.button href="{{ $u }}">X</x-ui.button>', ['u' => '/e?a="><script>']);

        $this->assertStringNotContainsString('"><script>', $html);
    }
}
