// Extensões Tiptap de bloco: nó genérico <div> e listas com o atributo "listStyleType" (menus de estilo de lista).
// "Node" vem com o alias "TiptapNode": "Node" é também a interface global do DOM
// (Node.ELEMENT_NODE/TEXT_NODE) e importar sem alias a sombrearia.
import { Node as TiptapNode, mergeAttributes } from '@tiptap/core';
import BulletList from '@tiptap/extension-bullet-list';
import OrderedList from '@tiptap/extension-ordered-list';

// Nó genérico <div> — StarterKit só tem <p> (Paragraph) como bloco de texto
// simples; usado pelo item "Div" do submenu "Blocos" do menu de formato.
export const Div = TiptapNode.create({
    name: 'div',
    group: 'block',
    content: 'inline*',
    parseHTML() {
        return [{ tag: 'div' }];
    },
    renderHTML({ HTMLAttributes }) {
        return ['div', mergeAttributes(HTMLAttributes), 0];
    },
    addCommands() {
        return {
            setDiv: () => ({ commands }) => commands.setNode(this.name),
        };
    },
});

// Listas com atributo "listStyleType" — usado pelos menus de estilo dos
// botões de lista (setBulletListStyle()/setOrderedListStyle() em
// window.tiptapEditor()), igual ao "List Styles" do TinyMCE.
export const BulletListWithStyle = BulletList.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            listStyleType: {
                default: null,
                parseHTML: (element) => element.style.listStyleType || null,
                renderHTML: (attributes) => (attributes.listStyleType ? { style: `list-style-type: ${attributes.listStyleType}` } : {}),
            },
        };
    },
});

export const OrderedListWithStyle = OrderedList.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            listStyleType: {
                default: null,
                parseHTML: (element) => element.style.listStyleType || null,
                renderHTML: (attributes) => (attributes.listStyleType ? { style: `list-style-type: ${attributes.listStyleType}` } : {}),
            },
        };
    },
});
