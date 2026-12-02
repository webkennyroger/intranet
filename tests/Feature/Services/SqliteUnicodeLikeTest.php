<?php

use App\Models\Article;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pdo\Sqlite;

// O LIKE nativo do SQLite só ignora maiúsculas ASCII; a conexão passa a usar o
// SqliteUnicodeLike, que também ignora acentos (buscar "estagio" acha "ESTÁGIO").

function sqlLike(?string $text, ?string $pattern, ?string $escape = null): int|string|null
{
    return $escape === null
        ? DB::scalar('select ? like ?', [$text, $pattern])
        : DB::scalar('select ? like ? escape ?', [$text, $pattern, $escape]);
}

test('the sqlite connection is the one that carries the custom LIKE', function () {
    expect(DB::connection()->getPdo())->toBeInstanceOf(Sqlite::class);
});

test('LIKE ignores case and accents in Portuguese text', function (string $text, string $pattern) {
    expect(sqlLike($text, $pattern))->toBe(1);
})->with([
    'upper case with accents vs lower case' => ['ESTÁGIO PROBATÓRIO', '%estágio%'],
    'accented text vs plain term' => ['Estágio Probatório', '%estagio%'],
    'plain text vs accented term' => ['estagio', 'ESTÁGIO'],
    'cedilla and tilde' => ['ação', 'AÇÃO'],
    'cedilla and tilde, plain term' => ['ação', 'acao'],
    'training title' => ['Capacitação em Direitos Humanos', '%capacitacao%humanos%'],
    'ascii only' => ['Mural de Avisos', '%MURAL%'],
    'whole word' => ['Defensoria', 'defensoria'],
    'multi-line text' => ["primeira linha\nsegunda linha", '%segunda%'],
]);

test('LIKE still refuses what does not match', function (string $text, string $pattern) {
    expect(sqlLike($text, $pattern))->toBe(0);
})->with([
    'different word' => ['estágio', '%capacitacao%'],
    'term must match the whole text without wildcards' => ['estágio probatório', 'estagio'],
    'prefix only' => ['estágio', 'probatorio%'],
]);

test('percent and underscore keep their wildcard meaning', function (string $text, string $pattern, int $expected) {
    expect(sqlLike($text, $pattern))->toBe($expected);
})->with([
    'percent at both ends' => ['qualquer coisa', '%coisa%', 1],
    'percent in the middle' => ['abc123xyz', 'abc%xyz', 1],
    'underscore is exactly one character' => ['abc', 'a_c', 1],
    'underscore does not match two' => ['abc', 'a__c', 0],
    'underscore does not match zero' => ['ac', 'a_c', 0],
    'underscore matches an accented letter' => ['ação', 'a_ao', 1],
]);

test('the escape character makes a wildcard literal', function (string $text, string $pattern, string $escape, int $expected) {
    expect(sqlLike($text, $pattern, $escape))->toBe($expected);
})->with([
    'literal percent' => ['100%', '100!%', '!', 1],
    'literal percent does not match another character' => ['100x', '100!%', '!', 0],
    'literal underscore' => ['a_b', 'a!_b', '!', 1],
    'literal underscore does not match another character' => ['axb', 'a!_b', '!', 0],
    'escaped escape' => ['a!b', 'a!!b', '!', 1],
    'backslash escape, as Laravel uses for table names' => ['sqlite_sequence', 'sqlite'.chr(92).'_%', chr(92), 1],
    'backslash escape does not match a different character' => ['sqliteXsequence', 'sqlite'.chr(92).'_%', chr(92), 0],
    'wildcard still works next to an escaped one' => ['5% de desconto', '5!% %', '!', 1],
]);

test('regex characters in the pattern are plain text', function (string $text, string $pattern, int $expected) {
    expect(sqlLike($text, $pattern))->toBe($expected);
})->with([
    'dot' => ['a.b', 'a.b', 1],
    'dot is not any character' => ['axb', 'a.b', 0],
    'parentheses' => ['(x)', '(x)', 1],
    'plus' => ['a+b', 'a+b', 1],
    'brackets' => ['[abc]', '[abc]', 1],
    'brackets are not a class' => ['a', '[abc]', 0],
    'caret and dollar' => ['^x$', '^x$', 1],
    'slash' => ['a/b', 'a/b', 1],
]);

test('LIKE with NULL is NULL, as in SQL', function () {
    expect(sqlLike(null, '%a%'))->toBeNull()
        ->and(sqlLike('abc', null))->toBeNull();
});

test('NOT LIKE follows the same rule', function () {
    expect(DB::scalar('select ? not like ?', ['ESTÁGIO', 'estagio']))->toBe(0)
        ->and(DB::scalar('select ? not like ?', ['ESTÁGIO', 'capacitacao']))->toBe(1);
});

test('an Eloquent search finds accented and upper case titles from a plain lower case term', function () {
    Article::factory()->create(['title' => 'ESTÁGIO PROBATÓRIO DOS DEFENSORES']);
    Article::factory()->create(['title' => 'Capacitação em Direitos Humanos']);

    expect(Article::where('title', 'like', '%estagio%')->count())->toBe(1)
        ->and(Article::where('title', 'like', '%CAPACITAÇÃO%')->count())->toBe(1)
        ->and(Article::where('title', 'like', '%capacitacao%')->count())->toBe(1)
        ->and(Article::where('title', 'like', '%inexistente%')->count())->toBe(0);
});

test('the schema inspection that uses a LIKE with an escape keeps working', function () {
    $tables = collect(Schema::getTables())->pluck('name');

    expect($tables)->toContain('users')
        ->and($tables->contains(fn (string $table): bool => str_starts_with($table, 'sqlite_')))->toBeFalse();
});
