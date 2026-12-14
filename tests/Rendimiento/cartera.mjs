import { chromium } from 'playwright-core';
import { writeFile } from 'node:fs/promises';
import assert from 'node:assert/strict';

const [, , url, modo] = process.argv;
assert.match(url, /^http:\/\/127\.0\.0\.1:\d+$/);
const muestras = modo === 'diagnostico' ? 3 : 30;
const browser = await chromium.launch({ channel: 'chrome', headless: true });
try {
    const pagina = await browser.newPage({ locale: 'es-BO', viewport: { width: 1440, height: 960 } });
    const errores = [];
    pagina.on('pageerror', error => errores.push(error.message));
    pagina.on('response', respuesta => {
        if (respuesta.status() >= 400) errores.push(respuesta.status() + ' ' + new URL(respuesta.url()).pathname);
    });
    console.log('Chrome ' + browser.version() + ' · ' + muestras + ' cargas consecutivas');
    const login = await pagina.goto(url + '/login');
    assert.equal(login.status(), 200);
    await pagina.fill('input[name=email]', 'pr08@example.test');
    await pagina.fill('input[name=password]', process.env.PR08_CLAVE);
    await pagina.click('button[type=submit]');
    await pagina.waitForURL(url + '/dashboard', { timeout: 15000 });
    const resultados = [];
    for (let i = 1; i <= muestras; i++) {
        const respuesta = await pagina.goto(url + '/cartera', { waitUntil: 'load' });
        assert.equal(respuesta.status(), 200);
        assert.equal(pagina.url(), url + '/cartera');
        // Esperar los importes finales, incluidas las animaciones, y una oportunidad de pintado.
        await pagina.waitForFunction(() => {
            const tarjetas = [...document.querySelectorAll('.tarjeta-dato .tabular-nums')];
            const importes = tarjetas.map(el => Number(el.innerText.replace(/\D/g, '')) / 100);
            const esperados = [4375000, 3500000, 250000, 250000, 375000, 30625000, 24500000, 1750000, 1750000, 2625000];
            return tarjetas.length === 10 && tarjetas.every((el, j) => el.offsetWidth && importes[j] === esperados[j])
                && document.querySelector('tbody tr')?.innerText.includes('Cliente PR08 0001')
                && document.body.innerText.includes('Compradores en mora (1000)') && !!window.Livewire;
        }, null, { timeout: 10000 });
        const dato = await pagina.evaluate(async () => {
            await document.fonts.ready;
            await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve())));
            const nav = performance.getEntriesByType('navigation')[0];
            return { lista: performance.now(), respuesta: nav.responseEnd, bytes: nav.decodedBodySize };
        });
        assert.deepEqual(errores, []);
        assert.equal(await pagina.locator('tbody tr').count(), 25);
        resultados.push(dato);
        console.log(i + ' · ' + dato.lista.toFixed(1) + ' ms · HTML ' + dato.bytes + ' bytes');
    }
    await pagina.locator('button[wire\\:click^="nextPage"]:visible').first().click();
    await pagina.getByText('Cliente PR08 0026', { exact: true }).waitFor({ state: 'visible' });
    assert.deepEqual(errores, []);
    const tiempos = resultados.map(r => r.lista).sort((a, b) => a - b);
    const p90 = tiempos[Math.ceil(tiempos.length * 0.90) - 1];
    const archivo = 'storage/app/' + modo + '-cartera.csv';
    await writeFile(archivo, ['carga,respuesta_ms,cartera_lista_ms,html_bytes',
        ...resultados.map((r, i) => [i + 1, r.respuesta.toFixed(3), r.lista.toFixed(3), r.bytes].join(',')),
    ].join('\n') + '\n');
    console.log('Mediciones en ' + archivo);
    if (modo === 'pr08') {
        console.log('RNF-02 · P90 ' + p90.toFixed(3) + ' ms · ' + (p90 < 3000 ? 'CUMPLE' : 'NO CUMPLE'));
        if (p90 >= 3000) process.exitCode = 1;
    }
} finally {
    await browser.close();
}
