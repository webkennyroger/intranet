<?php

namespace App\Livewire\Admin;

use App\Models\Article;
use App\Models\BirthdayBanner;
use App\Models\Document;
use App\Models\Event;
use App\Models\Media;
use App\Models\Photo;
use App\Services\ActivityLogger;
use App\Services\StoredFiles;
use App\Services\UploadRules;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Biblioteca de Mídia: reúne num só lugar todo arquivo real já enviado por
 * upload no sistema, organizado em uma pasta por seção de conteúdo (Mural,
 * Notícia, SOS DPEMT, Fotos, Documentos, Eventos, Aniversariantes) — cada
 * arquivo aparece na pasta da seção que o usa, nunca numa "biblioteca"
 * solta sem dono. Os uploads feitos direto aqui (guardados em `Media`)
 * continuam exigindo escolher antes uma origem nas abas de filtro
 * (Documentos ou Fotos), já que não têm um registro próprio de onde vieram.
 * Renomear/excluir aqui agem sobre o conteúdo real dono do arquivo (Article,
 * Photo, Document, Media, BirthdayBanner ou um campo específico de Event) —
 * cada "ownerType" decide o que é seguro fazer (e qual permissão exige, ver
 * PERMISSIONS); evento e banner não entram em "canRename" porque o nome
 * exibido já é o título/nome do próprio registro, não um rótulo do arquivo
 * em si. Vídeos não entram porque hoje são só links de embed
 * (YouTube/Vimeo), não upload.
 *
 * Três regras valem para todo o arquivo: documento que só tem link (sem
 * arquivo enviado) não aparece, porque não há arquivo; a imagem de um banner
 * de aniversariantes é obrigatória (a coluna não aceita nulo), então excluí-la
 * aqui exclui o banner inteiro; e nenhum arquivo sai do disco sem passar
 * pelo `StoredFiles`, depois de o registro ser excluído/atualizado, já que o
 * mesmo caminho pode estar em uso por outro módulo.
 */
class MediaLibraryIndex extends Component
{
    use WithFileUploads, WithPagination;

    private const PER_PAGE = 9;

    /** Quanto tempo o tamanho de um arquivo existente fica em cache (a lista confere cada arquivo no disco). */
    private const FILE_SIZE_CACHE_SECONDS = 120;

    /**
     * Extensões aceitas no upload direto (imagens e documentos de escritório),
     * conferidas pelo nome e pelo conteúdo real do arquivo (UploadRules::types,
     * que também aceita .doc/.xls/.ppt antigos) — o arquivo vai pro disco
     * público, então HTML, SVG ou scripts ficam de fora.
     *
     * @var list<string>
     */
    public const UPLOAD_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx'];

    /** Tamanho máximo, em KB, de cada arquivo enviado direto aqui (10 MB), abaixo do teto de 64 MB do upload. */
    public const UPLOAD_MAX_KB = 10240;

    /**
     * Permissão exigida para renomear/excluir um item, por "ownerType": quem
     * não a tem nem vê o botão (flags canRename/canDelete) e as actions
     * respondem 403. Evento e artigo só perdem o arquivo (capa/anexo), nunca o
     * registro, por isso excluir pede "update"; mídia solta, foto, documento e
     * banner são excluídos por inteiro e pedem "delete".
     *
     * @var array<string, array{rename?: string, delete: string}>
     */
    private const PERMISSIONS = [
        'media' => ['rename' => 'media.update', 'delete' => 'media.delete'],
        'photo' => ['rename' => 'photos.update', 'delete' => 'photos.delete'],
        'document' => ['rename' => 'documents.update', 'delete' => 'documents.delete'],
        'event' => ['delete' => 'events.update'],
        'article' => ['rename' => 'articles.update', 'delete' => 'articles.update'],
        'birthday-banner' => ['delete' => 'birthday-banners.delete'],
    ];

    /**
     * Pastas-raiz (Fotos/Documentos, por tipo de arquivo) e as subpastas
     * reais que cada uma agrupa — aparecem sempre, mesmo vazias, pra deixar
     * claro de cara onde cada seção do site guarda imagem e onde guarda
     * documento. "Eventos" entra nas duas porque um evento pode ter capa
     * (imagem) e anexo (documento) ao mesmo tempo.
     */
    private const FOLDER_SOURCES = [
        'Fotos' => ['Mural', 'Notícia', 'SOS DPEMT', 'Galeria', 'Aniversariantes', 'Conselho Superior', 'Eventos'],
        'Documentos' => ['Documentos', 'Eventos'],
    ];

    public string $search = '';

    public string $source = '';

    public string $view = 'list';

    /** @var array<int, TemporaryUploadedFile> */
    public array $newMediaFiles = [];

    public ?int $renamingMediaId = null;

    public ?string $renamingOwnerType = null;

    public string $renamingName = '';

    /** @var array<int, string> */
    public array $selected = [];

    /**
     * Liga durante bulkDelete() pra cada exclusão individual não disparar
     * seu próprio toast — só o resumo no final.
     */
    private bool $suppressToast = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSource(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    /**
     * Todos os itens já com o filtro de busca aplicado, mas AINDA sem o
     * filtro de subpasta (`source`) — é o universo usado tanto pra montar
     * as contagens de cada cartão quanto, com o filtro de `source` aplicado
     * em cima, pra listar os arquivos de dentro de uma subpasta.
     */
    private function searchedItems(): Collection
    {
        $items = $this->allMedia;

        if ($this->search !== '') {
            $items = $items->filter(fn (array $item) => Str::contains($item['name'], $this->search, ignoreCase: true));
        }

        return $items->values();
    }

    /**
     * Contagem/tamanho de cada subpasta real de uma pasta-raiz (Fotos ou
     * Documentos), restrita ao tipo de arquivo daquela pasta-raiz — é o que
     * faz "Eventos" mostrar só a capa (imagem) do lado de Fotos e só o
     * anexo (documento) do lado de Documentos.
     *
     * @param  array<int, string>  $sourceNames
     * @return Collection<int, array{source: string, count: int, size: int}>
     */
    private function statsFor(Collection $items, string $type, array $sourceNames): Collection
    {
        $typed = $items->where('type', $type);

        return collect($sourceNames)->map(fn (string $source) => [
            'source' => $source,
            'count' => $typed->where('source', $source)->count(),
            'size' => $typed->where('source', $source)->sum('size'),
        ]);
    }

    /**
     * Chave única de seleção de um item (não tem "id" próprio — é
     * montado a partir do dono real do arquivo): "ownerType:ownerId:fieldIndex".
     * Um artigo com várias categorias aparece uma vez em cada pasta, todas com
     * o mesmo arquivo: a pasta entra no fim da chave ("article:7::Mural"), senão
     * marcar uma linha marcaria todas e os totais sairiam duplicados.
     */
    public static function selectionKey(array $item): string
    {
        $key = "{$item['ownerType']}:{$item['ownerId']}:{$item['fieldIndex']}";

        return $item['ownerType'] === 'article' ? "{$key}:{$item['source']}" : $key;
    }

    /**
     * Os arquivos reais que uma seleção alcança, sem repetição: as linhas de um
     * mesmo artigo em pastas diferentes apontam para a mesma imagem e só podem
     * ser excluídas uma vez. Cada alvo é [ownerType, ownerId, fieldIndex].
     *
     * @param  array<int, string>  $selected
     * @return array<string, array{0: string, 1: int, 2: ?int}>
     */
    public static function selectionTargets(array $selected): array
    {
        $targets = [];

        foreach ($selected as $key) {
            [$ownerType, $ownerId, $fieldIndex] = array_pad(explode(':', (string) $key, 4), 3, '');
            $fieldIndex = $fieldIndex !== '' ? (int) $fieldIndex : null;

            $targets["{$ownerType}:{$ownerId}:{$fieldIndex}"] ??= [$ownerType, (int) $ownerId, $fieldIndex];
        }

        return $targets;
    }

    /**
     * Pastas que aceitam envio direto (todas as subpastas reais, sem repetir
     * "Eventos", que está nas duas pastas-raiz).
     *
     * @return list<string>
     */
    public static function uploadSources(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::FOLDER_SOURCES))));
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageKeys = $this->searchedItems()
            ->when($this->source !== '', fn ($items) => $items->where('source', $this->source))
            ->filter(fn (array $item) => $item['canDelete'])
            ->forPage($this->getPage(), self::PER_PAGE)
            ->map(fn (array $item) => self::selectionKey($item))
            ->values()
            ->all();

        if (array_diff($pageKeys, $this->selected) === []) {
            $this->selected = array_values(array_diff($this->selected, $pageKeys));
        } else {
            $this->selected = array_values(array_unique(array_merge($this->selected, $pageKeys)));
        }
    }

    public function deselectAll(): void
    {
        $this->selected = [];
    }

    /**
     * Exclui os arquivos selecionados, cada um uma vez (ver selectionTargets()).
     * Um item que outro admin já excluiu desde que a lista foi aberta não dá
     * 404 no meio da seleção: é pulado e o aviso diz quantos já não existiam.
     */
    public function bulkDelete(): void
    {
        $deleted = 0;
        $missing = 0;

        $this->suppressToast = true;

        try {
            foreach (self::selectionTargets($this->selected) as [$ownerType, $ownerId, $fieldIndex]) {
                if (! isset(self::PERMISSIONS[$ownerType])) {
                    continue;
                }

                try {
                    $this->deleteItem($ownerType, $ownerId, $fieldIndex);
                    $deleted++;
                } catch (ModelNotFoundException) {
                    $missing++;
                }
            }
        } finally {
            $this->suppressToast = false;
        }

        $this->selected = [];

        $message = "{$deleted} arquivo(s) excluído(s) com sucesso.";

        if ($missing > 0) {
            $message .= " {$missing} já tinha(m) sido excluído(s) por outra pessoa.";
        }

        $this->dispatch('toast', title: 'Mídia', message: $message, variant: $deleted > 0 ? 'danger' : 'warning');
    }

    /**
     * Dispara ao soltar/escolher um ou vários arquivos de uma vez no botão
     * "Enviar arquivo" — cada arquivo gera seu próprio registro `Media`.
     */
    public function updatedNewMediaFiles(): void
    {
        abort_unless(auth()->user()->can('media.create'), 403);

        try {
            $this->validate(
                ['newMediaFiles.*' => ['file', ...UploadRules::types(self::UPLOAD_EXTENSIONS), 'max:'.self::UPLOAD_MAX_KB]],
                attributes: ['newMediaFiles.*' => 'arquivo'],
            );
        } catch (ValidationException $exception) {
            // O Livewire acrescenta os próximos envios a esta lista: sem
            // esvaziá-la, o arquivo recusado ficaria nela e faria todo envio
            // seguinte falhar de novo até recarregar a página.
            $this->newMediaFiles = [];

            throw $exception;
        }

        // Regra: só pode enviar depois de escolher uma pasta — é ela que
        // define onde o arquivo aparece/pertence, em vez de cair numa
        // "biblioteca" solta sem categoria.
        if ($this->source === '') {
            $this->newMediaFiles = [];
            $this->addError('newMediaFiles', 'Selecione uma pasta antes de enviar um arquivo.');

            return;
        }

        // "source" é uma propriedade pública, editável pelo navegador, e vai
        // direto para a coluna do registro: só as pastas que a tela oferece valem.
        try {
            $this->validate(
                ['source' => ['required', 'string', 'max:100', Rule::in(self::uploadSources())]],
                attributes: ['source' => 'pasta'],
            );
        } catch (ValidationException $exception) {
            $this->newMediaFiles = [];

            throw $exception;
        }

        $count = 0;

        foreach ($this->newMediaFiles as $file) {
            // Não é ->store(): o Office antigo aceito como OLE2 ficaria sem extensão.
            $path = UploadRules::store($file, 'media');

            Media::create([
                'name' => $file->getClientOriginalName(),
                'path' => $path,
                'source' => $this->source,
                'user_id' => auth()->id(),
            ]);
            $count++;
        }

        $this->newMediaFiles = [];
        $this->dispatch('toast', title: 'Mídia', message: $count > 1 ? "{$count} arquivos enviados com sucesso." : 'Arquivo enviado com sucesso.', variant: 'success');
    }

    public function deleteMedia(int $mediaId): void
    {
        $this->authorizeItem('media', 'delete');

        $media = Media::findOrFail($mediaId);
        $media->delete();
        $this->removeFile($media->path);

        $this->maybeDispatchDeleteToast('Arquivo excluído com sucesso.');
    }

    public function openRenameModal(string $ownerType, int $ownerId, string $currentName): void
    {
        $this->renamingOwnerType = $ownerType;
        $this->renamingMediaId = $ownerId;
        $this->renamingName = $currentName;
        $this->dispatch('open-modal', 'media-rename');
    }

    /**
     * Renomear só troca o nome exibido (rótulo do arquivo solto, legenda da
     * foto, título do documento ou do artigo): o caminho do arquivo no disco
     * nunca muda, então nenhuma coluna que o referencia fica quebrada. Nome
     * igual ao atual não grava nada nem mostra o toast de sucesso.
     */
    public function renameItem(): void
    {
        $this->authorizeItem($this->renamingOwnerType, 'rename');

        $this->renamingName = trim($this->renamingName);
        $this->validate(['renamingName' => 'required|string|max:255'], attributes: ['renamingName' => 'nome']);

        $renamed = match ($this->renamingOwnerType) {
            'media' => $this->renameMedia(),
            'photo' => $this->renamePhoto(),
            'document' => $this->renameDocument(),
            'article' => $this->renameArticle(),
        };

        if ($renamed) {
            $this->dispatch('media-item-renamed', ownerType: $this->renamingOwnerType, ownerId: $this->renamingMediaId, name: $this->renamingName);
        }

        $this->renamingMediaId = null;
        $this->renamingOwnerType = null;
        $this->dispatch('close-modal', 'media-rename');

        if ($renamed) {
            $this->dispatch('toast', title: 'Mídia', message: 'Arquivo renomeado com sucesso.', variant: 'success');
        } else {
            $this->dispatch('toast', title: 'Mídia', message: 'O nome informado é igual ao atual, nada foi alterado.', variant: 'warning');
        }
    }

    /**
     * O nome de um arquivo solto é o nome do próprio arquivo: não pode ter
     * caracteres que o sistema de arquivos recusa nem sequência de caminho
     * ("..") e mantém a extensão que já tem (trocar ".pdf" por ".exe" na
     * etiqueta enganaria quem baixa o arquivo).
     */
    private function renameMedia(): bool
    {
        $media = Media::findOrFail($this->renamingMediaId);
        $currentExtension = strtolower(pathinfo($media->name, PATHINFO_EXTENSION));

        $this->validate(['renamingName' => [function (string $attribute, mixed $value, Closure $fail) use ($currentExtension): void {
            if (preg_match('~[\\\\/:*?"<>|\x00-\x1F\x7F]|\.\.~', $value) === 1) {
                $fail('O nome do arquivo não pode ter os caracteres \ / : * ? " < > | nem "..".');
            } elseif (pathinfo($value, PATHINFO_FILENAME) === '') {
                $fail('Informe um nome para o arquivo antes da extensão.');
            } elseif (strtolower(pathinfo($value, PATHINFO_EXTENSION)) !== $currentExtension) {
                $fail($currentExtension === '' ? 'O nome do arquivo não pode ter extensão.' : "Mantenha a extensão .{$currentExtension} no nome do arquivo.");
            }
        }]]);

        $media->update(['name' => $this->renamingName]);

        return $media->wasChanged('name');
    }

    private function renamePhoto(): bool
    {
        $photo = Photo::findOrFail($this->renamingMediaId);

        if ($this->photoName($photo) === $this->renamingName) {
            return false;
        }

        $photo->update(['caption' => $this->renamingName]);

        return true;
    }

    private function renameArticle(): bool
    {
        $article = Article::findOrFail($this->renamingMediaId);
        $article->update(['title' => $this->renamingName]);

        return $article->wasChanged('title');
    }

    private function renameDocument(): bool
    {
        $document = Document::findOrFail($this->renamingMediaId);
        $document->update(['title' => $this->renamingName]);

        return $document->wasChanged('title');
    }

    /**
     * Nome que a foto mostra na lista: a legenda e, sem legenda, o título do
     * álbum — por isso "renomear" para esse nome também não muda nada.
     */
    private function photoName(Photo $photo): string
    {
        return $photo->caption ?: $photo->album?->title ?? 'Foto';
    }

    /**
     * Permissão do usuário para renomear/excluir um item deste tipo de dono
     * (ver PERMISSIONS): tipo desconhecido ou sem aquela ação nunca é permitido.
     */
    private function canActOn(?string $ownerType, string $action): bool
    {
        $permission = self::PERMISSIONS[(string) $ownerType][$action] ?? null;

        return $permission !== null && auth()->user()->can($permission);
    }

    private function authorizeItem(?string $ownerType, string $action): void
    {
        abort_unless($this->canActOn($ownerType, $action), 403);
    }

    /**
     * A capa do álbum é um caminho de foto: se a foto excluída era a capa, a
     * capa passa para outra foto do álbum ANTES de o arquivo ser apagado, senão
     * a própria capa contaria como referência e o arquivo ficaria no disco.
     */
    public function deletePhoto(int $photoId): void
    {
        $this->authorizeItem('photo', 'delete');

        $photo = Photo::findOrFail($photoId);
        $album = $photo->album;
        $wasCover = $album && $album->cover_image_path === $photo->image_path;

        $photo->delete();

        if ($wasCover) {
            $album->update(['cover_image_path' => $album->photos()->first()?->image_path]);
        }

        $this->removeFile($photo->image_path);

        $this->maybeDispatchDeleteToast('Foto excluída com sucesso.');
    }

    public function deleteDocument(int $documentId): void
    {
        $this->authorizeItem('document', 'delete');

        $document = Document::findOrFail($documentId);
        $document->delete();
        ActivityLogger::deleted($document);
        $this->removeFile($document->file_path);

        $this->maybeDispatchDeleteToast('Documento excluído com sucesso.');
    }

    /**
     * Remove só o arquivo (capa ou anexo) de um evento, sem excluir o
     * evento em si — por isso usa o gate de atualizar, não de excluir.
     */
    public function deleteEventFile(int $eventId, int $fieldIndex): void
    {
        $this->authorizeItem('event', 'delete');

        $event = Event::findOrFail($eventId);
        $column = $fieldIndex === 0 ? 'cover_image' : 'file_path';
        $path = $event->{$column};

        $event->update([$column => null]);
        $this->removeFile($path);

        $this->maybeDispatchDeleteToast('Arquivo excluído com sucesso.');
    }

    /**
     * Remove só a imagem de capa de um artigo, sem excluir o artigo em si.
     */
    public function deleteArticleFile(int $articleId): void
    {
        $this->authorizeItem('article', 'delete');

        $article = Article::findOrFail($articleId);
        $path = $article->featured_image;

        $article->update(['featured_image' => null]);
        $this->removeFile($path);

        $this->maybeDispatchDeleteToast('Imagem excluída com sucesso.');
    }

    /**
     * A imagem é obrigatória num banner de aniversariantes (`image_path` não
     * aceita nulo), então excluir o arquivo exclui o banner inteiro — o mês
     * fica livre para receber um novo. Por apagar o registro, pede a
     * permissão de excluir banners, não a de atualizar.
     */
    public function deleteBirthdayBanner(int $bannerId): void
    {
        $this->authorizeItem('birthday-banner', 'delete');

        $banner = BirthdayBanner::findOrFail($bannerId);
        $banner->delete();
        ActivityLogger::deleted($banner);
        $this->removeFile($banner->image_path);

        $this->maybeDispatchDeleteToast('Banner excluído com sucesso.');
    }

    /**
     * Tira o arquivo do disco, se nenhum outro registro o usa (StoredFiles), e
     * esquece o tamanho guardado dele em cache (ver fileSize()).
     */
    private function removeFile(?string $path): void
    {
        StoredFiles::deleteIfUnreferenced($path);

        if ($path !== null) {
            Cache::forget(self::fileSizeCacheKey($path));
        }
    }

    private static function fileSizeCacheKey(string $path): string
    {
        return 'media-library:size:'.md5($path);
    }

    /**
     * Tamanho do arquivo no disco público, ou null se ele não existe. A lista
     * confere todos os arquivos (existência + tamanho = I/O por arquivo) a cada
     * atualização da tela, então o tamanho de um arquivo que existe fica em cache
     * por pouco tempo, e a exclusão feita aqui o esquece (removeFile()). Arquivo
     * ausente nunca vai para o cache: um upload novo aparece na hora.
     */
    private function fileSize(string $path): ?int
    {
        $key = self::fileSizeCacheKey($path);

        if (($size = Cache::get($key)) !== null) {
            return $size;
        }

        $disk = Storage::disk('public');

        if (! $disk->fileExists($path)) {
            return null;
        }

        $size = $disk->size($path);
        Cache::put($key, $size, self::FILE_SIZE_CACHE_SECONDS);

        return $size;
    }

    private function maybeDispatchDeleteToast(string $message): void
    {
        if (! $this->suppressToast) {
            $this->dispatch('toast', title: 'Mídia', message: $message, variant: 'danger');
        }
    }

    /**
     * Ponto único de exclusão chamado pela view (dropdown da tabela, botão
     * da grade e painel de prévia): decide qual exclusão real rodar a
     * partir do "ownerType" do item, sem a view precisar saber o nome de
     * cada método específico.
     */
    public function deleteItem(string $ownerType, int $ownerId, ?int $fieldIndex = null): void
    {
        match ($ownerType) {
            'media' => $this->deleteMedia($ownerId),
            'photo' => $this->deletePhoto($ownerId),
            'document' => $this->deleteDocument($ownerId),
            'event' => $this->deleteEventFile($ownerId, $fieldIndex ?? 0),
            'article' => $this->deleteArticleFile($ownerId),
            'birthday-banner' => $this->deleteBirthdayBanner($ownerId),
            default => null,
        };
    }

    /**
     * Varre todos os módulos com arquivo real (documentos, fotos, mídia
     * solta, eventos, artigos e banners) + confere cada caminho no disco —
     * isso é relativamente caro (table scan + I/O por item), daí o
     * #[Computed]: sem ele, render() e searchedItems() repetiam a mesma
     * varredura duas vezes a cada atualização.
     *
     * @return Collection<int, array{name: string, url: string, path: string, size: int, source: string, type: string, date: Carbon, ownerType: ?string, ownerId: ?int, fieldIndex: ?int, canRename: bool, canDelete: bool, icon: string, gradient: string}>
     */
    #[Computed]
    public function allMedia(): Collection
    {
        $items = collect();

        foreach (Document::all() as $document) {
            $items->push($this->item($document->title, $document->file_path, 'Documentos', $document->created_at, ownerType: 'document', ownerId: $document->id));
        }

        foreach (Photo::with('album')->get() as $photo) {
            $items->push($this->item($this->photoName($photo), $photo->image_path, 'Galeria', $photo->created_at, ownerType: 'photo', ownerId: $photo->id));
        }

        foreach (Media::all() as $media) {
            $items->push($this->item($media->name, $media->path, $media->source ?? 'Outros', $media->created_at, ownerType: 'media', ownerId: $media->id));
        }

        foreach (Event::all() as $event) {
            if ($event->cover_image) {
                $items->push($this->item($event->title, $event->cover_image, 'Eventos', $event->created_at, ownerType: 'event', ownerId: $event->id, fieldIndex: 0));
            }
            if ($event->file_path) {
                $items->push($this->item($event->title, $event->file_path, 'Eventos', $event->created_at, ownerType: 'event', ownerId: $event->id, fieldIndex: 1));
            }
        }

        foreach (Article::with('categories')->get() as $article) {
            if (! $article->featured_image) {
                continue;
            }

            $folders = $article->categories->isNotEmpty() ? $article->categories->pluck('name') : collect(['Mural']);

            foreach ($folders as $folder) {
                $items->push($this->item($article->title, $article->featured_image, $folder, $article->created_at, ownerType: 'article', ownerId: $article->id));
            }
        }

        foreach (BirthdayBanner::all() as $banner) {
            if (! $banner->image_path) {
                continue;
            }

            $items->push($this->item(BirthdayBanner::monthNames()[$banner->month] ?? 'Banner', $banner->image_path, 'Aniversariantes', $banner->created_at, ownerType: 'birthday-banner', ownerId: $banner->id));
        }

        return $items->filter(fn (?array $item) => $item !== null)->sortByDesc('date')->values();
    }

    /**
     * Monta o item da lista, ou devolve null quando não há arquivo a mostrar:
     * caminho vazio (documento só com link) ou arquivo que não existe mais no
     * disco. As flags canRename/canDelete já consideram a permissão do
     * usuário no módulo dono do arquivo.
     *
     * @return array{name: string, url: string, path: string, size: int, source: string, type: string, date: Carbon, ownerType: ?string, ownerId: ?int, fieldIndex: ?int, canRename: bool, canDelete: bool, icon: string, gradient: string}|null
     */
    private function item(string $name, ?string $path, string $source, Carbon $date, ?string $ownerType = null, ?int $ownerId = null, ?int $fieldIndex = null): ?array
    {
        $size = $path === null ? null : $this->fileSize($path);

        if ($size === null) {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], true);
        $style = $this->iconStyleFor($extension);

        return [
            'name' => $name,
            'url' => Storage::url($path),
            'path' => $path,
            'size' => $size,
            'source' => $source,
            'type' => $isImage ? 'image' : 'document',
            'date' => $date,
            'ownerType' => $ownerType,
            'ownerId' => $ownerId,
            'fieldIndex' => $fieldIndex,
            'canRename' => $this->canActOn($ownerType, 'rename'),
            'canDelete' => $this->canActOn($ownerType, 'delete'),
            'icon' => $style['icon'],
            'gradient' => $style['gradient'],
        ];
    }

    /**
     * Ícone e gradiente de fundo por extensão, pra documentos (imagens
     * mostram a miniatura de verdade, não precisam disso).
     *
     * @return array{icon: string, gradient: string}
     */
    private function iconStyleFor(string $extension): array
    {
        return match ($extension) {
            'pdf' => ['icon' => 'file-pdf', 'gradient' => 'from-rose-500/25 to-rose-500/10'],
            'doc', 'docx' => ['icon' => 'file-word', 'gradient' => 'from-blue-500/25 to-blue-500/10'],
            'ppt', 'pptx' => ['icon' => 'file-powerpoint', 'gradient' => 'from-amber-500/25 to-amber-500/10'],
            'xls', 'xlsx', 'csv' => ['icon' => 'file-excel', 'gradient' => 'from-emerald-500/25 to-emerald-500/10'],
            'mp4', 'mov', 'webm' => ['icon' => 'file-video', 'gradient' => 'from-purple-500/25 to-purple-500/10'],
            'mp3', 'wav', 'ogg' => ['icon' => 'file-audio', 'gradient' => 'from-teal-500/25 to-teal-500/10'],
            default => ['icon' => 'file-lines', 'gradient' => 'from-slate-500/25 to-slate-500/10'],
        };
    }

    public static function sourceIcon(string $source): string
    {
        return match ($source) {
            'Documentos' => 'file-lines',
            'Fotos', 'Galeria' => 'images',
            'Eventos' => 'calendar-days',
            'Mural' => 'thumbtack',
            'Notícia' => 'newspaper',
            'SOS DPEMT' => 'circle-exclamation',
            'Aniversariantes' => 'cake-candles',
            'Conselho Superior' => 'user-tie',
            default => 'circle-question',
        };
    }

    public static function sourceColor(string $source): string
    {
        return match ($source) {
            'Documentos' => '#D97706',
            'Fotos', 'Galeria' => '#DB2777',
            'Eventos' => '#299CDB',
            'Mural' => '#0C4A34',
            'Notícia' => '#2563EB',
            'SOS DPEMT' => '#DC2626',
            'Aniversariantes' => '#7C3AED',
            'Conselho Superior' => '#059669',
            default => '#64748B',
        };
    }

    /**
     * Monta a chamada JS (`$wire.deleteItem(...)`) de exclusão de um item,
     * já no formato esperado por `deleteItem()` — a view não precisa saber
     * o nome do método real de cada origem.
     *
     * @param  array{ownerType: ?string, ownerId: ?int, fieldIndex: ?int}  $item
     */
    public static function deleteAction(array $item): string
    {
        $fieldIndex = $item['fieldIndex'] !== null ? $item['fieldIndex'] : 'null';

        return "deleteItem('{$item['ownerType']}', {$item['ownerId']}, {$fieldIndex})";
    }

    /**
     * Texto do diálogo de confirmação de excluir um item. O arquivo de um
     * banner é o próprio banner, então o aviso diz que o registro também sai.
     *
     * @param  array{ownerType: ?string, name: string}  $item
     */
    public static function deleteConfirmation(array $item): string
    {
        return match ($item['ownerType']) {
            'birthday-banner' => "Excluir esta imagem exclui o banner de {$item['name']} por completo, e o mês ficará sem banner. Confirma?",
            default => 'Confirma a exclusão deste arquivo?',
        };
    }

    /**
     * Texto do diálogo de exclusão em massa, com o aviso dos banners quando
     * há algum na seleção (as chaves de seleção vêm de selectionKey()).
     *
     * @param  array<int, string>  $selected
     */
    public static function bulkDeleteConfirmation(array $selected): string
    {
        $message = 'Confirma a exclusão de '.count(self::selectionTargets($selected)).' arquivo(s) selecionado(s)?';

        if (collect($selected)->contains(fn (string $key) => str_starts_with($key, 'birthday-banner:'))) {
            $message .= ' Os banners de aniversariantes selecionados serão excluídos por completo.';
        }

        return $message;
    }

    public static function formatSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        return number_format($bytes / 1024, 0).' KB';
    }

    public function render()
    {
        $allItems = $this->allMedia;
        $searched = $this->searchedItems();

        $media = $this->source !== '' ? $searched->where('source', $this->source) : $searched;
        $media = $media->values();

        // A lista é paginada em memória (o paginateClamped só aceita consulta):
        // sem isto, excluir o último item da última página deixaria a tela
        // vazia numa página que deixou de existir, mesmo com itens nas anteriores.
        $lastPage = max(1, (int) ceil($media->count() / self::PER_PAGE));

        if ($this->getPage() > $lastPage) {
            $this->setPage($lastPage);
        }

        $page = $this->getPage();
        $paginatedMedia = new LengthAwarePaginator(
            $media->forPage($page, self::PER_PAGE)->values(),
            $media->count(),
            self::PER_PAGE,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );

        // Todas as subpastas reais num flat list — base do gráfico de rosca
        // (que não separa por pasta-raiz, só soma tudo por subpasta).
        $sources = ['Mural', 'Notícia', 'SOS DPEMT', 'Galeria', 'Documentos', 'Eventos', 'Aniversariantes', 'Conselho Superior'];
        $sourceStats = collect($sources)->map(fn (string $source) => [
            'source' => $source,
            'count' => $searched->where('source', $source)->count(),
            'size' => $searched->where('source', $source)->sum('size'),
        ]);

        return view('livewire.admin.media-library-index', [
            'media' => $paginatedMedia,
            'sourceStats' => $sourceStats,
            // Os dois grupos visíveis de cartão (Fotos/Documentos), cada um
            // já com suas subpastas reais sempre à mostra — nada escondido
            // atrás de um clique.
            'photoFolders' => $this->statsFor($searched, 'image', self::FOLDER_SOURCES['Fotos']),
            'documentFolders' => $this->statsFor($searched, 'document', self::FOLDER_SOURCES['Documentos']),
            'totalCount' => $allItems->count(),
            'totalSize' => $allItems->sum('size'),
        ])->layout('layouts.admin', ['title' => 'Biblioteca de Mídia']);
    }
}
