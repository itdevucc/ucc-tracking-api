import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const context = vm.createContext({});
vm.runInContext(fs.readFileSync('public/vendor/searoute.min.js', 'utf8'), context);
globalThis.window = { L: {}, SeaRouteTS: context.SeaRouteTS };
const source = fs.readFileSync('resources/js/maritime-map.js', 'utf8')
    .replace('  state.initMap(); state.observeMapSize();', '  return state;');
const { mountMaritimeMap } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));
const state = await mountMaritimeMap({}, [], () => {});
const point = (lng, lat) => ({ lng, lat });
// Coordenadas representativas de los puertos visibles; sin consultar el booking.
const sanAntonio = point(-71.62, -33.58);
const valparaiso = point(-71.63, -33.03);
const hongKong = point(114.2, 22.3);
const local = state.segmentCoordinates(sanAntonio, valparaiso, false);
assert.equal(local.usesFallback, false, 'Los puertos conectados al mismo nodo son válidos');
assert.deepEqual(local.coordinates[0], [sanAntonio.lat, sanAntonio.lng]);
assert.deepEqual(local.coordinates.at(-1), [valparaiso.lat, valparaiso.lng]);
for (const [from, to] of [[valparaiso, hongKong], [hongKong, valparaiso]]) {
    const segment = state.segmentCoordinates(from, to, false);
    assert.equal(segment.usesFallback, false);
    const displayed = state.unwrapCoordinates(segment.coordinates, from.lng);
    for (let i = 1; i < displayed.length; i++) {
        assert(Math.abs(displayed[i][1] - displayed[i - 1][1]) <= 180, 'Sin líneas que crucen todo el mapa');
    }
    assert(Math.max(...displayed.map(p => p[1])) - Math.min(...displayed.map(p => p[1])) < 180);
    assert(Math.abs((displayed.at(-1)[1] - to.lng) % 360) === 0, 'Destino en la misma copia del mundo');
}
assert.equal(state.segmentCoordinates(sanAntonio, valparaiso, true).usesFallback, false);
window.SeaRouteTS = { seaRoute() { throw new Error('red no disponible'); } };
assert.equal(state.segmentCoordinates(valparaiso, hongKong, false).usesFallback, true, 'Conserva aviso ante fallos reales');
const fallback = state.unwrapCoordinates(state.greatCircleCoordinates(valparaiso, hongKong), valparaiso.lng);
assert(fallback.every((p, i) => !i || Math.abs(p[1] - fallback[i - 1][1]) <= 180));
console.log('OK: mismo nodo, Pacífico en ambos sentidos, destino, tramo terrestre y respaldo.');
