// Recuadro para firmar con el dedo, un lápiz o el mouse. La usan firmar.php y consentimientos.php.
function RecuadroFirma(lienzo) {
    const ctx = lienzo.getContext('2d');
    let dibujando = false;
    let largo = 0;      // recorrido del trazo: evita enviar un punto o un roce
    let previo = null;

    function limpiar() {
        // La imagen siempre mide igual que el recuadro en pantalla, sin pasar de 1000 de ancho
        const r = lienzo.getBoundingClientRect();
        const escala = Math.min(window.devicePixelRatio || 1, 1000 / (r.width || 1000));
        lienzo.width = Math.round(r.width * escala);
        lienzo.height = Math.round(r.height * escala);
        ctx.setTransform(escala, 0, 0, escala, 0, 0);
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, r.width, r.height);
        ctx.lineWidth = 2.6;
        ctx.lineCap = ctx.lineJoin = 'round';
        ctx.strokeStyle = '#0a1f44';
        largo = 0;
    }
    function punto(e) {
        const r = lienzo.getBoundingClientRect();
        return { x: e.clientX - r.left, y: e.clientY - r.top };
    }
    lienzo.addEventListener('pointerdown', function (e) {
        e.preventDefault();
        if (lienzo.setPointerCapture) { try { lienzo.setPointerCapture(e.pointerId); } catch (err) { /* puntero simulado */ } }
        dibujando = true;
        previo = punto(e);
    });
    lienzo.addEventListener('pointermove', function (e) {
        if (!dibujando) return;
        e.preventDefault();
        const p = punto(e);
        ctx.beginPath();
        ctx.moveTo(previo.x, previo.y);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
        largo += Math.hypot(p.x - previo.x, p.y - previo.y);
        previo = p;
    });
    ['pointerup', 'pointercancel'].forEach(t => lienzo.addEventListener(t, () => { dibujando = false; }));

    return { limpiar: limpiar, hayFirma: () => largo > 80, imagen: () => lienzo.toDataURL('image/png') };
}
