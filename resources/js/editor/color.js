// Paleta fixa e conversões de cor (HSV/RGB/hex) do modal "Seletor de cor" do editor Tiptap — feitas na mão, sem biblioteca de cores.

// Paleta fixa do dropdown de "Cor do texto"/"Cor de destaque" (3 linhas de
// 6: cores vivas, versão escura das mesmas cores, escala de cinza) — igual
// ao seletor de cor do Google Docs, que é a referência pedida.
export const COLOR_PRESETS = [
    '#059669', '#eab308', '#f97316', '#ef4444', '#ec4899', '#3b82f6',
    '#0f766e', '#a16207', '#c2410c', '#b91c1c', '#be185d', '#1d4ed8',
    '#ffffff', '#d1d5db', '#9ca3af', '#6b7280', '#374151', '#000000',
];

// Conversões de cor usadas pelo modal "Seletor de cor" (quadrado de
// saturação/valor + barra de matiz + campos R/G/B/hex) — na mão, sem
// biblioteca, igual ao resto do realce/formatação do editor (ver html-code.js).
export function hsvToRgb(h, s, v) {
    s /= 100;
    v /= 100;
    const c = v * s;
    const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
    const m = v - c;
    let r = 0, g = 0, b = 0;
    if (h < 60) { r = c; g = x; b = 0; }
    else if (h < 120) { r = x; g = c; b = 0; }
    else if (h < 180) { r = 0; g = c; b = x; }
    else if (h < 240) { r = 0; g = x; b = c; }
    else if (h < 300) { r = x; g = 0; b = c; }
    else { r = c; g = 0; b = x; }
    return {
        r: Math.round((r + m) * 255),
        g: Math.round((g + m) * 255),
        b: Math.round((b + m) * 255),
    };
}

export function rgbToHsv(r, g, b) {
    r /= 255;
    g /= 255;
    b /= 255;
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const d = max - min;
    let h = 0;
    if (d !== 0) {
        if (max === r) h = (((g - b) / d) % 6);
        else if (max === g) h = (b - r) / d + 2;
        else h = (r - g) / d + 4;
        h *= 60;
        if (h < 0) h += 360;
    }
    const s = max === 0 ? 0 : (d / max) * 100;
    const v = max * 100;
    return { h, s, v };
}

export function rgbToHex(r, g, b) {
    return '#' + [r, g, b].map((n) => Math.max(0, Math.min(255, Math.round(n))).toString(16).padStart(2, '0')).join('');
}

export function hexToRgb(hex) {
    const match = hex.trim().replace('#', '').match(/^([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i);
    if (!match) {
        return null;
    }
    return { r: parseInt(match[1], 16), g: parseInt(match[2], 16), b: parseInt(match[3], 16) };
}
