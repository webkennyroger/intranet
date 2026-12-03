// Ícones SVG (paths + montagem da string) usados pelos NodeViews/plugins do editor Tiptap, que são DOM puro e não passam pelo Blade.

// Ícones SVG (string, 16x16, stroke atual) usados na barrinha flutuante da
// imagem — mesmos paths dos botões de alinhar/etc. da toolbar principal,
// só que montados via DOM puro aqui porque o NodeView não passa por Blade.
export const ICON_PATHS = {
    alignLeft: 'M3 6h18M3 12h12M3 18h16',
    alignCenter: 'M4 6h16M8 12h8M4 18h12',
    alignRight: 'M3 6h18M9 12h12M5 18h16',
    alignNone: 'M3 6h18M3 12h18M3 18h18',
    // Usados pela caixa "Solte o arquivo aqui" do ImagePlaceholder (ver extensions/image-placeholder.js).
    imagePlaceholder: 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z',
    uploadFile: 'M3 7a2 2 0 012-2h3.172a2 2 0 011.414.586l1.828 1.828A2 2 0 0012.828 8H19a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7zM12 17v-6m0 0l-2.5 2.5M12 11l2.5 2.5',
    linkUrl: 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1',
    back: 'M15 19l-7-7 7-7',
    apply: 'M5 13l4 4L19 7',
    // Alça de "pegar e mover" a tabela inteira (TableSelectAndMove, em
    // extensions/table-floating-toolbar.js) — seta nas 4 direções, igual ícone de "mover" do TinyMCE.
    move: 'M12 2v8m0 0l-3-3m3 3l3-3M12 22v-8m0 0l-3 3m3-3l3 3M2 12h8m0 0l-3-3m3 3l-3 3M22 12h-8m0 0l3-3m-3 3l3 3',
    // Usados pela barrinha flutuante de tabela (TableFloatingToolbar, em
    // extensions/table-floating-toolbar.js) — mesmo ícone de tabela do botão da toolbar principal.
    table: 'M3 5a2 2 0 012-2h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5zM3 10h18M3 15h18M9 3v18',
    trash: 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3M4 7h16',
    rowInsertBefore: 'M12 3v6M8 6l4-4 4 4M4 15h16M4 20h16',
    rowInsertAfter: 'M4 4h16M4 9h16M12 15v6m-4-3l4 4 4-4',
    rowDelete: 'M4 8h16M4 16h16M9 9l6 6M15 9l-6 6',
    colInsertBefore: 'M3 12h6M6 8l-4 4 4 4M16 3v18M21 3v18',
    colInsertAfter: 'M3 3v18M8 3v18M15 12h6m-3-4l4 4-4 4',
    colDelete: 'M8 3v18M16 3v18M10 9l4 6M14 9l-4 6',
};

export function svgIcon(path, size = 14) {
    return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="${path}"></path></svg>`;
}
