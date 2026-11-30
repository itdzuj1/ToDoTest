<?php

use Illuminate\Support\Facades\DB;

// Служебные таблицы Laravel не описываем; всё остальное в схеме public должно иметь описание.
const UNDOCUMENTED_TABLES = ['migrations', 'sessions', 'cache', 'cache_locks'];

/**
 * @return list<string>
 */
function schemaObjectsWithoutComments(string $sql): array
{
    $placeholders = implode(', ', array_fill(0, count(UNDOCUMENTED_TABLES), '?'));

    return array_map(
        fn (object $row): string => $row->name,
        DB::select(str_replace(':excluded', $placeholders, $sql), UNDOCUMENTED_TABLES),
    );
}

it('applies schemaspy.sql to the migrated schema without errors', function () {
    // Комментарий к несуществующей таблице, колонке, ограничению или индексу оборвёт выполнение.
    DB::unprepared(file_get_contents(base_path('storage/schemaspy/schemaspy.sql')));

    expect(DB::selectOne("select obj_description('tasks'::regclass, 'pg_class') as comment")->comment)
        ->toBe('Задачи внутри todo-списков');
});

it('describes every table and column of the schema in schemaspy.sql', function () {
    DB::unprepared(file_get_contents(base_path('storage/schemaspy/schemaspy.sql')));

    $tables = schemaObjectsWithoutComments(<<<'SQL'
        select c.relname as name
        from pg_class c
        join pg_namespace n on n.oid = c.relnamespace
        where n.nspname = 'public' and c.relkind = 'r'
          and c.relname not in (:excluded)
          and obj_description(c.oid, 'pg_class') is null
        order by 1
        SQL);

    // created_at и updated_at одинаковы во всех таблицах и в описании не нуждаются.
    $columns = schemaObjectsWithoutComments(<<<'SQL'
        select c.relname || '.' || a.attname as name
        from pg_attribute a
        join pg_class c on c.oid = a.attrelid
        join pg_namespace n on n.oid = c.relnamespace
        where n.nspname = 'public' and c.relkind = 'r'
          and c.relname not in (:excluded)
          and a.attnum > 0 and not a.attisdropped
          and a.attname not in ('created_at', 'updated_at')
          and col_description(c.oid, a.attnum) is null
        order by 1
        SQL);

    expect($tables)->toBe([])
        ->and($columns)->toBe([]);
});
