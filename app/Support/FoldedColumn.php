<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Grammars\MySqlGrammar;

/**
 * Coloana citită ca text, cu litere mici și fără diacritice românești (vezi TextSearch).
 */
final class FoldedColumn implements Expression
{
    public function __construct(private readonly string $column) {}

    public function getValue(Grammar $grammar): string
    {
        $type = $grammar instanceof MySqlGrammar ? 'CHAR' : 'TEXT';
        $sql = 'CAST('.$grammar->wrap($this->column)." AS {$type})";

        foreach (TextSearch::FOLD as $from => $to) {
            $sql = "REPLACE({$sql}, '{$from}', '{$to}')";
        }

        return "LOWER({$sql})";
    }
}
