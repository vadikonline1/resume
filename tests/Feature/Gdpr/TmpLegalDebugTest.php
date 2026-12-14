<?php

test('debug legal article', function () {
    config(['legal.operator' => 'Test Operator']);
    $html = (string) $this->get('/en/privacy')->getContent();
    $start = strpos($html, '<article');
    $end = strpos($html, '</article>');
    $article = $start === false ? 'NO ARTICLE' : substr($html, $start, ($end === false ? 4000 : $end - $start + 10));
    fwrite(STDOUT, "\n=====DEBUG-LEN ".strlen($html)." ARTICLE ".strlen($article)."=====\n");
    fwrite(STDOUT, substr($article, 0, 6000));
    fwrite(STDOUT, "\n=====DEBUG-END=====\n");
    expect(true)->toBeTrue();
});
