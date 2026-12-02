<?php

namespace App\Livewire\Admin\Photos;

use App\Models\PhotoAlbum;
use App\Services\ActivityLogger;
use App\Services\StoredFiles;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Formulário admin de criação/edição de álbuns de fotos: dados do álbum e
 * upload de múltiplas fotos, além de remover fotos já cadastradas.
 */
class PhotoAlbumForm extends Component
{
    use WithFileUploads;

    /**
     * Regras de cada foto enviada: imagem JPG, PNG, GIF ou WebP de até 4 MB
     * (bem abaixo do teto de 64 MB do upload temporário do Livewire).
     *
     * @var list<string>
     */
    private const PHOTO_RULES = ['image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'];

    /**
     * Máximo de fotos novas por salvamento: limita o trabalho de um único
     * "Salvar" (cada foto é copiada para o disco público).
     */
    private const MAX_NEW_PHOTOS = 50;

    public ?PhotoAlbum $album = null;

    #[Validate('required|string|max:255')]
    public string $title = '';

    #[Validate('nullable|string|max:1000')]
    public string $description = '';

    #[Validate('nullable|date')]
    public string $eventDate = '';

    public array $newPhotos = [];

    /** @var array<int, int> */
    public array $selectedPhotoIds = [];

    public function mount(?PhotoAlbum $album = null): void
    {
        if ($album) {
            $this->album = $album;
            $this->title = $album->title;
            $this->description = (string) $album->description;
            $this->eventDate = $album->event_date?->format('Y-m-d') ?? '';
        }
    }

    public function removePhoto(int $photoId): void
    {
        abort_unless(auth()->user()->can('photos.delete'), 403);

        $this->deletePhotos([$photoId]);
    }

    /**
     * Exclui de uma vez todas as fotos marcadas na grade "Fotos do álbum"
     * — sem isso o admin precisava clicar no "×" foto por foto, inviável
     * num álbum com dezenas/centenas de fotos.
     */
    public function removeSelectedPhotos(): void
    {
        abort_unless(auth()->user()->can('photos.delete'), 403);

        $this->deletePhotos($this->selectedPhotoIds);
        $this->selectedPhotoIds = [];
    }

    /**
     * Marca/desmarca de uma vez todas as fotos já salvas do álbum.
     */
    public function toggleSelectAllPhotos(): void
    {
        $allIds = $this->album?->photos->pluck('id')->all() ?? [];

        $this->selectedPhotoIds = count($this->selectedPhotoIds) === count($allIds) ? [] : $allIds;
    }

    /**
     * Remove as fotos informadas (restrito a este álbum) e, se a capa do
     * álbum estava entre as apagadas, reatribui pra próxima foto que
     * sobrou — sem isso o álbum ficaria com uma capa quebrada/inexistente.
     * Depois, apaga do disco os arquivos das fotos removidas: o caminho vem
     * do banco (nunca da propriedade pública do componente) e é lido antes de
     * excluir; o arquivo só sai se nenhum outro registro o referenciar, e isso
     * é conferido depois de trocar a capa, que também o referenciava.
     *
     * @param  array<int, int>  $photoIds
     */
    private function deletePhotos(array $photoIds): void
    {
        if (! $this->album || $photoIds === []) {
            return;
        }

        $photos = $this->album->photos()->whereIn('id', $photoIds)->get();

        if ($photos->isEmpty()) {
            return;
        }

        $paths = $photos->pluck('image_path')->unique();
        $deletingCover = $this->album->cover_image_path !== null && $paths->contains($this->album->cover_image_path);

        $this->album->photos()->whereIn('id', $photos->modelKeys())->delete();

        if ($deletingCover) {
            $this->album->update(['cover_image_path' => $this->album->photos()->first()?->image_path]);
        }

        foreach ($paths as $path) {
            StoredFiles::deleteIfUnreferenced($path);
        }

        $this->dispatch('toast', title: 'Álbum de Fotos', message: $photos->count() === 1 ? 'Foto removida com sucesso.' : $photos->count().' fotos removidas com sucesso.', variant: 'danger');
    }

    /**
     * Tira uma foto da lista de uploads pendentes (ainda não salvos) antes
     * de clicar em "Salvar" — ex. o admin escolheu/arrastou fotos demais
     * e quer tirar uma antes de enviar.
     */
    public function removeNewPhoto(int $index): void
    {
        unset($this->newPhotos[$index]);
        $this->newPhotos = array_values($this->newPhotos);
    }

    /**
     * Disparado quando o admin escolhe ou arrasta fotos: confere a permissão
     * e já descarta o que não vale — arquivo que não é imagem aceita (tipo ou
     * tamanho) e fotos acima do limite por envio. O campo aceita qualquer
     * arquivo ao arrastar, e a pré-visualização só funciona para imagens: um
     * PDF na lista quebraria a tela inteira até o formulário ser reaberto.
     */
    public function updatedNewPhotos(): void
    {
        $this->authorizeSave();
        $this->resetErrorBag('newPhotos');

        $accepted = array_values(array_filter(
            $this->newPhotos,
            fn ($photo): bool => Validator::make(['photo' => $photo], ['photo' => self::PHOTO_RULES])->passes(),
        ));

        $messages = [];

        if (count($accepted) < count($this->newPhotos)) {
            $messages[] = (count($this->newPhotos) - count($accepted)).' arquivo(s) ignorado(s): envie imagens JPG, PNG, GIF ou WebP de até 4 MB.';
        }

        if (count($accepted) > self::MAX_NEW_PHOTOS) {
            $messages[] = 'Limite de '.self::MAX_NEW_PHOTOS.' fotos por vez: as demais foram ignoradas.';
        }

        $this->newPhotos = array_slice($accepted, 0, self::MAX_NEW_PHOTOS);

        if ($messages !== []) {
            $this->addError('newPhotos', implode(' ', $messages));
        }
    }

    /**
     * Exige a permissão de gravar neste álbum: criar, se ele é novo, ou
     * editar, se já existe.
     */
    private function authorizeSave(): void
    {
        abort_unless(auth()->user()->can($this->album ? 'photos.update' : 'photos.create'), 403);
    }

    public function save(): void
    {
        $this->authorizeSave();

        $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'eventDate' => 'nullable|date',
            'newPhotos' => 'array|max:'.self::MAX_NEW_PHOTOS,
            'newPhotos.*' => self::PHOTO_RULES,
        ]);

        $data = [
            'title' => $this->title,
            'description' => $this->description !== '' ? $this->description : null,
            'event_date' => $this->eventDate !== '' ? $this->eventDate : null,
        ];

        $isNew = ! $this->album;

        if ($this->album) {
            $changes = ActivityLogger::diff($this->album, $data);

            // O model devolve "event_date" como Carbon e o formulário, como texto:
            // o diff sempre os vê diferentes. Só conta como alteração se o dia mudou.
            if ($this->album->event_date?->toDateString() === $data['event_date']) {
                unset($changes['event_date']);
            }

            $this->album->update($data);
            if ($changes !== []) {
                ActivityLogger::updated($this->album, $changes);
            }
            $album = $this->album;
        } else {
            // Álbum novo entra publicado — despublicar é uma ação separada
            // na tabela (togglePublish), não um campo deste formulário.
            $album = PhotoAlbum::create($data + ['is_published' => true]);
            ActivityLogger::created($album);
        }

        // Continua a numeração a partir da última foto existente, para que
        // as novas entrem depois das já cadastradas em vez de embaralhar a ordem.
        $nextOrder = ($album->photos()->max('order') ?? 0) + 1;

        foreach ($this->newPhotos as $photo) {
            $album->photos()->create([
                'image_path' => $photo->store('photos', 'public'),
                'order' => $nextOrder++,
            ]);
        }

        // Define a primeira foto como capa automaticamente, só se o álbum
        // ainda não tiver uma — assim o admin não precisa escolher capa à mão.
        if (! $album->cover_image_path && ($coverPath = $album->photos()->first()?->image_path)) {
            $album->update(['cover_image_path' => $coverPath]);
        }

        $this->dispatch('photo-album-saved');
        $this->dispatch('toast', title: 'Álbum de Fotos', message: $isNew ? 'Álbum criado com sucesso.' : 'Álbum atualizado com sucesso.', variant: 'success');
        $this->reset(['title', 'description', 'eventDate', 'newPhotos']);
    }

    public function render()
    {
        return view('livewire.admin.photos.photo-album-form');
    }
}
