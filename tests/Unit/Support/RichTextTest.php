<?php

use App\Support\RichText;

test('plain text stays as it is and is shown with line breaks', function () {
    expect(RichText::clean("  Prima linie\nA doua  "))->toBe("Prima linie\nA doua")
        ->and(RichText::toHtml("A < B\nC"))->toBe("A &lt; B<br>\nC")
        ->and(RichText::plain('Text simplu'))->toBe('Text simplu');
});

test('only safe tags survive, without attributes', function () {
    $html = RichText::clean('<div onclick="x()"><strong style="color:red">Bold</strong> și <em>italic</em></div>'
        .'<script>alert(1)</script><img src=x onerror=alert(1)><ul><li>Unu</li><li>Doi</li></ul><span>span</span>');

    expect($html)->toBe('<div><strong>Bold</strong> și <em>italic</em></div><ul><li>Unu</li><li>Doi</li></ul>span');
});

test('links keep only http, https and mailto addresses', function () {
    expect(RichText::clean('<a href="https://example.com" class="x">site</a>'))
        ->toBe('<a href="https://example.com" rel="noopener nofollow" target="_blank">site</a>')
        ->and(RichText::clean('<a href="javascript:alert(1)">rău</a>'))->toBe('rău')
        ->and(RichText::clean('<a href="mailto:ana@example.com">mail</a>'))->toContain('href="mailto:ana@example.com"');
});

test('html without text is empty and plain text keeps lines', function () {
    expect(RichText::clean('<div><br></div><p> </p>'))->toBe('')
        ->and(RichText::plain('<div>Unu</div><ul><li>Doi &amp; trei</li><li>Patru</li></ul>'))->toBe("Unu\nDoi & trei\nPatru");
});
