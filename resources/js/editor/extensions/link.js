// Extensões Tiptap de link: atributo "title" extra e atalho Ctrl+K que abre o modal "Inserir/editar link".
import { Extension } from '@tiptap/core';
import Link from '@tiptap/extension-link';

// Link com atributo "title" — a extensão oficial já tem href/target/rel,
// mas não "title" (usado no campo "Título" do modal "Inserir/editar link").
export const LinkWithTitle = Link.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            title: {
                default: null,
                parseHTML: (element) => element.getAttribute('title'),
                renderHTML: (attributes) => (attributes.title ? { title: attributes.title } : {}),
            },
        };
    },
});

// Ctrl+K abre o modal "Inserir/editar link" (ver openLinkModal() em
// window.tiptapEditor()) — dispara um evento DOM comum (não um custom
// event do Alpine) que sobe até a div raiz do componente, onde
// "x-on:open-link-modal" o escuta; é a mesma ponte usada por
// "tiptap-image-inserted" pro upload de imagem.
export const LinkShortcut = Extension.create({
    name: 'linkShortcut',
    addKeyboardShortcuts() {
        return {
            'Mod-k': () => {
                this.editor.view.dom.dispatchEvent(new CustomEvent('open-link-modal', { bubbles: true }));
                return true;
            },
        };
    },
});
