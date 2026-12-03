// Cálculo manual de posição de soltura e movimentação de nós (imagem/tabela) arrastados no editor Tiptap, já que o drag-and-drop nativo não reordena o documento.

// Acha onde soltar um nó arrastado na mão (ver dragstart manual da tabela e
// da imagem em extensions/) — acha o bloco de nível mais alto sob o cursor e
// decide "antes"/"depois" dele pela metade de cima/baixo. Usado em vez do
// drag-and-drop nativo do navegador porque esse mecanismo não reordena o
// documento neste editor (confirmado via instrumentação de dragstart/
// dragover/drop: os eventos disparam certinho, mas o documento nunca
// muda). Pra imagem soltada do LADO de outra, ver resolveImageDropPos
// abaixo — "posAtCoords" (usado aqui) não é confiável pra decidir
// esquerda/direita em áreas vazias ao lado de um bloco estreito.
export function resolveDropPos(view, clientX, clientY) {
    const coords = view.posAtCoords({ left: clientX, top: clientY });
    if (!coords) {
        return null;
    }
    const $pos = view.state.doc.resolve(coords.pos);
    const blockPos = $pos.depth > 0 ? $pos.before(1) : coords.pos;
    const blockNode = view.state.doc.nodeAt(blockPos);
    if (!blockNode) {
        return { pos: coords.pos, rect: null, side: 'after', targetPos: null, targetNode: null };
    }
    const blockDOM = view.nodeDOM(blockPos);
    if (!(blockDOM instanceof HTMLElement)) {
        return { pos: blockPos, rect: null, side: 'after', targetPos: null, targetNode: null };
    }

    const rect = blockDOM.getBoundingClientRect();
    const after = clientY > rect.top + rect.height / 2;
    return {
        pos: after ? blockPos + blockNode.nodeSize : blockPos,
        rect,
        side: after ? 'bottom' : 'top',
        targetPos: blockPos,
        targetNode: blockNode,
    };
}

// Acha a imagem mais próxima do cursor (por distância geométrica real até
// o retângulo de cada <img>, não por hit-testing de texto) — usado só pra
// decidir se um arraste de imagem deve soltar do LADO de outra imagem.
// "posAtCoords" (resolveDropPos acima) é ótimo pra achar posição em texto,
// mas em áreas vazias ao lado de uma imagem estreita (menor que a largura
// do editor) ele pode "pular" pro próximo bloco de forma imprevisível —
// medir a distância até as imagens de verdade é mais confiável aqui.
// Devolve null se não tiver nenhuma imagem a até 80px (quem chamou cai de
// volta pro resolveDropPos genérico, baseado em texto/parágrafo).
export function resolveImageDropPos(view, draggedImgEl, clientX, clientY) {
    const candidates = [...view.dom.querySelectorAll('img')].filter((el) => el !== draggedImgEl);
    let best = null;
    let bestDist = Infinity;
    for (const el of candidates) {
        const rect = el.getBoundingClientRect();
        const dx = Math.max(rect.left - clientX, 0, clientX - rect.right);
        const dy = Math.max(rect.top - clientY, 0, clientY - rect.bottom);
        const dist = Math.hypot(dx, dy);
        if (dist < bestDist) {
            bestDist = dist;
            best = { el, rect };
        }
    }
    if (!best || bestDist > 80) {
        return null;
    }

    const pos = view.posAtDOM(best.el, 0);
    const $pos = view.state.doc.resolve(pos);
    const blockPos = $pos.depth > 0 ? $pos.before(1) : pos;
    const blockNode = view.state.doc.nodeAt(blockPos);
    if (!blockNode || blockNode.type.name !== 'image') {
        return null;
    }

    const { rect } = best;
    const distances = {
        top: Math.abs(clientY - rect.top),
        bottom: Math.abs(clientY - rect.bottom),
        left: Math.abs(clientX - rect.left),
        right: Math.abs(clientX - rect.right),
    };
    const side = Object.keys(distances).reduce((a, b) => (distances[a] <= distances[b] ? a : b));
    const pastEnd = side === 'right' || side === 'bottom';
    return {
        pos: pastEnd ? blockPos + blockNode.nodeSize : blockPos,
        rect,
        side,
        targetPos: blockPos,
        targetNode: blockNode,
    };
}

// Acha se o cursor está perto da borda esquerda/direita de um bloco de
// TEXTO (parágrafo, título, citação etc. — imagem já é tratada acima, por
// distância real até os <img>) pra soltar a imagem arrastada do lado dele,
// flutuando (ver align/float em ResizableImage) em vez de empilhada
// embaixo. Sem isso, resolveDropPos só reconhece "em cima"/"embaixo" de
// qualquer bloco — nunca "do lado" de um parágrafo que não seja imagem.
export function resolveParagraphSideDropPos(view, clientX, clientY) {
    const coords = view.posAtCoords({ left: clientX, top: clientY });
    if (!coords) {
        return null;
    }
    const $pos = view.state.doc.resolve(coords.pos);
    const blockPos = $pos.depth > 0 ? $pos.before(1) : coords.pos;
    const blockNode = view.state.doc.nodeAt(blockPos);
    if (!blockNode || blockNode.type.name === 'image') {
        return null; // imagem alvo já é tratada por resolveImageDropPos
    }
    const blockDOM = view.nodeDOM(blockPos);
    if (!(blockDOM instanceof HTMLElement)) {
        return null;
    }

    // Só conta como "do lado" perto de uma das bordas (não o meio do
    // bloco) — senão qualquer ponto dentro de um parágrafo largo soltaria
    // do lado, mesmo bem no centro do texto.
    const rect = blockDOM.getBoundingClientRect();
    if (clientY < rect.top || clientY > rect.bottom) {
        return null;
    }
    const sideZone = Math.min(rect.width * 0.3, 160);
    if (clientX - rect.left < sideZone) {
        return { pos: blockPos, rect, side: 'left', targetPos: blockPos, targetNode: blockNode };
    }
    if (rect.right - clientX < sideZone) {
        return { pos: blockPos, rect, side: 'right', targetPos: blockPos, targetNode: blockNode };
    }
    return null;
}

// Move um nó (imagem ou tabela) de [from, from+node.nodeSize) pra "dropPos"
// — mesma lógica nos dois lugares, por isso extraída aqui. "attrs", se
// passado, substitui os atributos do nó movido (usado pra imagem: ajustar
// o alinhamento conforme soltou do lado ou em cima/baixo de outra).
export function moveNodeTo(view, from, node, dropPos, attrs) {
    const nodeEnd = from + node.nodeSize;
    if (dropPos >= from && dropPos <= nodeEnd) {
        return false; // soltou dentro/perto do próprio lugar — não faz nada
    }
    const tr = view.state.tr;
    tr.delete(from, nodeEnd);
    const mappedDrop = tr.mapping.map(dropPos);
    const nodeToInsert = attrs ? node.type.create({ ...node.attrs, ...attrs }, node.content, node.marks) : node;
    tr.insert(mappedDrop, nodeToInsert);
    view.dispatch(tr);
    return true;
}
