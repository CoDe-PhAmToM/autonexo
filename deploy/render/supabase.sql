-- Ejecutar una sola vez en el SQL Editor de un proyecto NUEVO.
-- Genera la contraseña sin escribirla en el historial de consultas.
begin;
create schema autonexo;
revoke all on schema autonexo from public, anon, authenticated;
create temporary table acceso_inicial (clave text);
insert into acceso_inicial values (replace(gen_random_uuid()::text || gen_random_uuid()::text, '-', ''));
do $rol$
declare
    clave_app text := (select clave from acceso_inicial);
begin
    execute format('create role autonexo_app login noinherit nocreatedb nocreaterole password %L', clave_app);
end
$rol$;
grant usage, create on schema autonexo to autonexo_app;
grant connect on database postgres to autonexo_app;
delete from acceso_inicial returning clave as "DB_PASSWORD";
drop table pg_temp.acceso_inicial;
commit;
