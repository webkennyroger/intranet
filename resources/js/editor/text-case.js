// Transformação e detecção de caixa (minúsculas/MAIÚSCULAS/Primeira Letra Maiúscula) do menu "Aa" da toolbar do editor Tiptap.

// Transformações do menu "Aa" da toolbar (minúsculas/MAIÚSCULAS/Primeira
// Letra Maiúscula) — só mexe nos caracteres, nunca no tamanho da string,
// então as posições no documento não mudam (ver transformCase() em
// window.tiptapEditor()).
export function applyTextCase(text, mode) {
    if (mode === 'lowercase') {
        return text.toLowerCase();
    }
    if (mode === 'uppercase') {
        return text.toUpperCase();
    }
    if (mode === 'titlecase') {
        return text.replace(/\p{L}[\p{L}\p{M}']*/gu, (word) => word.charAt(0).toUpperCase() + word.slice(1).toLowerCase());
    }
    return text;
}

// Deduz a opção ativa do menu "Aa" a partir do texto selecionado — não é
// um estado guardado, é só uma leitura do texto atual (ver detectTextCase()
// em window.tiptapEditor()).
export function detectCase(text) {
    const letters = text.replace(/[^\p{L}]/gu, '');
    if (!letters) {
        return null;
    }
    if (letters === letters.toUpperCase() && letters !== letters.toLowerCase()) {
        return 'uppercase';
    }
    if (letters === letters.toLowerCase() && letters !== letters.toUpperCase()) {
        return 'lowercase';
    }
    const isTitleCase = text.split(/\s+/).filter(Boolean).every((word) => {
        const clean = word.replace(/[^\p{L}]/gu, '');
        return !clean || (clean[0] === clean[0].toUpperCase() && clean.slice(1) === clean.slice(1).toLowerCase());
    });
    return isTitleCase ? 'titlecase' : null;
}
