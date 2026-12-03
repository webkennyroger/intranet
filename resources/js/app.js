// Ponto de entrada do JS da intranet (carregado só pelo layout admin via @vite).
// Cada componente Alpine mora em seu módulo e é exposto em "window" aqui porque
// as views Blade o chamam por nome em x-data (ex.: x-data="tiptapEditor({...})"):
// o import de pacote nu (ex.: '@tiptap/core') só resolve quando o arquivo passa
// pelo Vite, por isso as fábricas vivem neste bundle e não em @script do Livewire.
import { tiptapEditor } from './editor/tiptap-editor.js';
import { dragDrop } from './drag-drop.js';

window.tiptapEditor = tiptapEditor;
window.dragDrop = dragDrop;
