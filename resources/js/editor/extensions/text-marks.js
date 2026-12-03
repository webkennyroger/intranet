// Extensões Tiptap de formatação de texto feitas à mão (fonte, tamanho, versalete, subtítulo), em cima do TextStyle já instalado em vez de pacotes extras.
import { Extension, Mark, mergeAttributes } from '@tiptap/core';

// Extensão de fonte, feita à mão em cima do TextStyle (já instalado) em vez
// de instalar "@tiptap/extension-font-family" — mesma técnica do pacote
// oficial: só adiciona o atributo "fontFamily" na marca "textStyle".
export const FontFamily = Extension.create({
    name: 'fontFamily',
    addOptions() {
        return { types: ['textStyle'] };
    },
    addGlobalAttributes() {
        return [{
            types: this.options.types,
            attributes: {
                fontFamily: {
                    default: null,
                    parseHTML: (element) => element.style.fontFamily,
                    renderHTML: (attributes) => {
                        if (!attributes.fontFamily) {
                            return {};
                        }

                        return { style: `font-family: ${attributes.fontFamily}` };
                    },
                },
            },
        }];
    },
    addCommands() {
        return {
            setFontFamily: (fontFamily) => ({ chain }) => chain().setMark('textStyle', { fontFamily }).run(),
        };
    },
});

// Extensão de tamanho de fonte, no mesmo molde da FontFamily acima (em
// cima do TextStyle já instalado, sem precisar do pacote oficial
// "@tiptap/extension-font-size", que nem existe separado — o próprio
// Tiptap recomenda esse padrão feito à mão).
export const FontSize = Extension.create({
    name: 'fontSize',
    addOptions() {
        return { types: ['textStyle'] };
    },
    addGlobalAttributes() {
        return [{
            types: this.options.types,
            attributes: {
                fontSize: {
                    default: null,
                    parseHTML: (element) => element.style.fontSize,
                    renderHTML: (attributes) => {
                        if (!attributes.fontSize) {
                            return {};
                        }

                        return { style: `font-size: ${attributes.fontSize}` };
                    },
                },
            },
        }];
    },
    addCommands() {
        return {
            setFontSize: (fontSize) => ({ chain }) => chain().setMark('textStyle', { fontSize }).run(),
        };
    },
});

// Marcas usadas pelo submenu "Estilos" do menu de formato — classes CSS
// simples (ver resources/css/app.css), diferente de Highlight (que já
// existe pra cor de destaque customizada e também aparece nesse submenu).
export const SmallCaps = Mark.create({
    name: 'smallCaps',
    parseHTML() {
        return [{ tag: 'span.ts-small-caps' }];
    },
    renderHTML({ HTMLAttributes }) {
        return ['span', mergeAttributes(HTMLAttributes, { class: 'ts-small-caps' }), 0];
    },
    addCommands() {
        return {
            toggleSmallCaps: () => ({ commands }) => commands.toggleMark(this.name),
        };
    },
});

export const Subtitle = Mark.create({
    name: 'subtitle',
    parseHTML() {
        return [{ tag: 'span.ts-subtitle' }];
    },
    renderHTML({ HTMLAttributes }) {
        return ['span', mergeAttributes(HTMLAttributes, { class: 'ts-subtitle' }), 0];
    },
    addCommands() {
        return {
            toggleSubtitle: () => ({ commands }) => commands.toggleMark(this.name),
        };
    },
});
