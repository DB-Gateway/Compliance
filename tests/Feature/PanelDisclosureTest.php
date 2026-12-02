<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Tests\TestCase;

class PanelDisclosureTest extends TestCase
{
    public function test_server_rendered_disclosures_match_the_trigger_and_include_the_footer(): void
    {
        foreach ([false, true] as $open) {
            $html = $this->blade(<<<'BLADE'
                <x-ui.panel title="Documents" disclosure="documents" :initially-open="$open">
                    <input name="reference">
                    <x-slot:footer><button>Save</button></x-slot:footer>
                </x-ui.panel>
                BLADE, ['open' => $open]);

            $dom = new DOMDocument;
            $dom->loadHTML((string) $html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($dom);
            $trigger = $xpath->query('//button[@aria-controls="documents-content"]')->item(0);
            $body = $xpath->query('//*[@id="documents-content"]')->item(0);

            $this->assertSame($open ? 'true' : 'false', $trigger->getAttribute('aria-expanded'));
            $this->assertSame(! $open, $body->hasAttribute('inert'));
            $this->assertSame(1, $xpath->query('.//input[@name="reference"]', $body)->length);
            $this->assertSame(1, $xpath->query('.//button[text()="Save"]', $body)->length);
        }
    }
}
