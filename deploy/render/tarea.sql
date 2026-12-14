-- Primero habilita pg_cron y pg_net y guarda los dos valores en Vault.
-- El horario de pg_cron en Supabase es UTC. En Bolivia son las 23:30.
do $validar$
begin
    if not exists (select 1 from vault.decrypted_secrets where name = 'autonexo_url'
        and decrypted_secret ~ '^https://[a-z0-9-]+[.]onrender[.]com$')
        or not exists (select 1 from vault.decrypted_secrets where name = 'autonexo_tarea'
        and length(decrypted_secret) >= 32) then
        raise exception 'Comprueba autonexo_url y autonexo_tarea en Vault';
    end if;
end
$validar$;
select cron.schedule('autonexo-respaldo', '30 3 * * *', $tarea$
    select net.http_post(
        url := (select decrypted_secret from vault.decrypted_secrets where name = 'autonexo_url') || '/tareas/respaldo',
        headers := jsonb_build_object('Content-Type', 'application/json', 'Authorization', 'Bearer ' ||
            (select decrypted_secret from vault.decrypted_secrets where name = 'autonexo_tarea')),
        body := '{}'::jsonb,
        timeout_milliseconds := 150000
    );
$tarea$);
