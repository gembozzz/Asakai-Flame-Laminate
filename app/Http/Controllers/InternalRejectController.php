<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\InternalReject;
use App\Models\ItemMaster;
use App\Http\Requests\InternalRejectFilterRequest;
use App\Services\ImageUploadException;
use App\Services\ImageUploadService;
use App\Services\InternalRejectColumnFilter;
use App\Services\QualityProductionSpecification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InternalRejectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date'   => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $employees = Employee::orderBy('employee_name')->get([
            'id',
            'nik',
            'employee_name',
            'departement',
            'employee_photo',
        ]);

        $itemMasters = ItemMaster::orderBy('customer')->get([
            'id_barang',
            'customer',
            'model',
            'fabric',
            'color',
            'foam',
            'ft',
            'backing',
            'wip_code',
        ]);
        $internalRejectLookups = [
            'employees' => $employees->map(fn(Employee $employee): array => [
                'id' => $employee->id,
                'nik' => $employee->nik,
                'employee_name' => $employee->employee_name,
                'departement' => $employee->departement,
                'employee_photo' => $employee->employee_photo,
            ])->values(),
            'itemMasters' => $itemMasters->map(function (ItemMaster $item): array {
                $createLabel = collect([
                    $item->customer,
                    $item->model,
                    $item->fabric,
                    $item->color,
                    $item->foam,
                    $item->ft,
                    $item->backing,
                    $item->wip_code,
                ])->filter()->implode(' | ');
                $editLabel = collect([
                    $item->customer,
                    $item->model,
                    $item->fabric,
                    $item->color,
                    $item->wip_code,
                ])->filter()->implode(' | ');

                return [
                    'id_barang' => $item->id_barang,
                    'customer' => $item->customer,
                    'model' => $item->model,
                    'fabric' => $item->fabric,
                    'color' => $item->color,
                    'foam' => $item->foam,
                    'ft' => $item->ft,
                    'backing' => $item->backing,
                    'wip_code' => $item->wip_code,
                    'label' => $createLabel,
                    'editLabel' => $editLabel,
                    'search' => strtolower(
                        $item->id_barang . ' ' . $createLabel . ' ' . $item->foam . ' ' . $item->ft . ' ' . $item->backing,
                    ),
                ];
            })->values(),
        ];
        $internalRejects = collect();

        return view('internal-reject.internal-reject', compact(
            'internalRejects',
            'employees',
            'itemMasters',
            'internalRejectLookups',
        ));
    }

    public function data(
        Request $request,
        ImageUploadService $images,
        InternalRejectColumnFilter $columnFilter,
    ): JsonResponse {
        $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:-1'],
            'search.value' => ['nullable', 'string', 'max:200'],
            'order' => ['nullable', 'array'],
            'order.*.column' => ['required_with:order', 'integer', 'min:0', 'max:12'],
            'order.*.dir' => ['required_with:order', 'in:asc,desc'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);
        $baseQuery = $this->dateFilteredQuery($request);
        $recordsTotal = (clone $baseQuery)->count('internal_rejects.id');

        $filteredQuery = clone $baseQuery;
        $search = trim((string) $request->input('search.value', ''));
        $columnFilter->applyGlobalSearch($filteredQuery, $search);
        $columnFilter->applyFilters($filteredQuery, $request->input('filters', []));
        $recordsFiltered = (clone $filteredQuery)->count('internal_rejects.id');

        $sortableColumns = [
            1 => 'internal_rejects.lot_production',
            2 => 'internal_rejects.finding_date',
            4 => 'internal_rejects.id_barang',
            5 => 'internal_rejects.production_type',
            9 => 'internal_rejects.defect_type',
            10 => 'internal_rejects.defect_qty',
        ];
        $orders = $request->input('order', []);
        $ordered = false;
        foreach ($orders as $order) {
            $column = (int) ($order['column'] ?? -1);
            $direction = ($order['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

            if (isset($sortableColumns[$column])) {
                $filteredQuery->orderBy($sortableColumns[$column], $direction);
                $ordered = true;
            } elseif ($column === 3) {
                $filteredQuery->orderBy(
                    Employee::query()
                        ->select('employee_name')
                        ->whereColumn('employees.id', 'internal_rejects.employee_id'),
                    $direction,
                );
                $ordered = true;
            } elseif (in_array($column, [6, 7, 8], true)) {
                $itemColumn = [6 => 'item_customer', 7 => 'item_model', 8 => 'item_fabric'][$column];
                $filteredQuery->orderBy(
                    $itemColumn,
                    $direction,
                );
                $ordered = true;
            }
        }
        if (! $ordered) {
            $filteredQuery->orderByDesc('internal_rejects.finding_date')->orderByDesc('internal_rejects.id');
        }

        $length = min(max((int) $request->input('length', 10), 1), 100);
        $startRow = max(0, (int) $request->input('start', 0));
        $canEdit = $request->user()->can('internal-reject.edit');
        $canDelete = $request->user()->can('internal-reject.delete');

        $rows = $filteredQuery
            ->select([
                'internal_rejects.id',
                'internal_rejects.employee_id',
                'internal_rejects.id_barang',
                'internal_rejects.production_type',
                'internal_rejects.item_customer',
                'internal_rejects.item_model',
                'internal_rejects.item_fabric_code',
                'internal_rejects.item_fabric',
                'internal_rejects.item_color',
                'internal_rejects.item_ft',
                'internal_rejects.item_foam',
                'internal_rejects.item_backing',
                'internal_rejects.item_wip_code',
                'internal_rejects.lot_production',
                'internal_rejects.finding_date',
                'internal_rejects.defect_type',
                'internal_rejects.defect_qty',
                'internal_rejects.defect_photo',
                'internal_rejects.notes',
            ])
            ->with([
                'employee:id,employee_name,employee_photo',
                'itemMaster:id_barang,customer,model,fabric_code,fabric,color,ft,foam,backing,wip_code',
                'photos:id,internal_reject_id,path',
            ])
            ->offset($startRow)
            ->limit($length)
            ->get()
            ->map(fn(InternalReject $reject): array => $this->mapDataTableRow(
                $reject,
                $images,
                $canEdit,
                $canDelete,
            ));

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    public function filterOptions(
        InternalRejectFilterRequest $request,
        InternalRejectColumnFilter $columnFilter,
    ): JsonResponse {
        $validated = $request->validated();
        $column = $validated['column'];
        $query = $this->dateFilteredQuery($request);
        $columnFilter->applyFilters($query, $validated['filters'] ?? [], $column);
        $columnFilter->applyGlobalSearch($query, $validated['global_search'] ?? '');

        return response()->json([
            'column' => $column,
            ...$columnFilter->options($query, $column, $validated['option_search'] ?? ''),
        ]);
    }

    private function dateFilteredQuery(Request $request): Builder
    {
        $start = $request->input('start_date');
        $end = $request->input('end_date');

        return InternalReject::query()
            ->when($start && $end, fn(Builder $query) => $query->whereDate('finding_date', '>=', $start)->whereDate('finding_date', '<=', $end))
            ->when($start && ! $end, fn(Builder $query) => $query->whereDate('finding_date', $start))
            ->when(! $start && $end, fn(Builder $query) => $query->whereDate('finding_date', $end));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $employees = Employee::orderBy('employee_name')->get([
            'id',
            'nik',
            'employee_name',
            'departement',
            'employee_photo',
        ]);

        $itemMasters = ItemMaster::orderBy('customer')->get([
            'id_barang',
            'customer',
            'model',
            'fabric',
            'color',
            'foam',
            'ft',
            'backing',
            'wip_code',
        ]);

        return view('internal-reject.create', compact('employees', 'itemMasters'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(
        Request $request,
        ImageUploadService $images,
        QualityProductionSpecification $specification,
    )
    {
        if (is_string($request->input('defect_qty'))) {
            $request->merge([
                'defect_qty' => str_replace(',', '.', trim($request->input('defect_qty'))),
            ]);
        }

        $productionType = $request->input('production_type');
        $isRegular = $productionType === 'regular';
        $request->merge($specification->normalizeInput($request->all()));
        if ($productionType === 'trial') {
            $request->merge(['id_barang' => null]);
        }

        $validatedData = $request->validate([
            'production_type' => ['required', 'string', 'in:regular,trial'],
            'id_barang' => $isRegular ? ['required', 'string', 'exists:item_masters,id_barang'] : ['exclude'],
            'employee_id' => ['required', 'exists:employees,id'],
            'lot_production' => ['nullable', 'date'],
            'finding_date' => ['required', 'date'],
            'defect_type' => ['required', 'in:curl,deform,dirty,miss process,no bonding,orange skin,foam bantat,wrinkle/fishbone,pin hole,galer,not center,dimensi', 'string', 'max:255'],
            'defect_qty' => ['required', 'numeric', 'min:0'],
            'defect_photos' => ['nullable', 'array', 'max:10'],
            'defect_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            ...($isRegular ? $specification->ignoredItemRules() : $specification->trialValidationRules()),
        ], array_merge(
            $this->imageValidationMessages(['defect_photos.*' => 'Setiap foto']),
            ['defect_photos.max' => 'Maksimal 10 foto yang dapat diunggah.']
        ));

        $itemMaster = $isRegular
            ? ItemMaster::query()->findOrFail($validatedData['id_barang'])
            : null;
        $validatedData = array_merge(
            $validatedData,
            $specification->snapshotAttributes($validatedData['production_type'], $itemMaster, $validatedData),
        );
        $validatedData['user_id'] = Auth::id();
        unset($validatedData['defect_photos']);
        $photoPaths = $this->storeInternalRejectPhotos($request, $images);
        $validatedData['defect_photo'] = $photoPaths[0] ?? '';

        try {
            DB::transaction(function () use ($validatedData, $photoPaths) {
                $internalReject = InternalReject::create($validatedData);
                foreach ($photoPaths as $path) {
                    $internalReject->photos()->create(['path' => $path]);
                }
            });
        } catch (\Throwable $exception) {
            $this->deleteInternalRejectPhotos($photoPaths, $images);
            throw $exception;
        }

        return redirect()
            ->route('internal-reject')
            ->with('success', 'Problem Internal berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(InternalReject $internalReject)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InternalReject $internalReject)
    {
        return view('internal-reject.edit', compact('internalReject'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        Request $request,
        InternalReject $internalReject,
        ImageUploadService $images,
        QualityProductionSpecification $specification,
    )
    {
        if (is_string($request->input('defect_qty'))) {
            $request->merge([
                'defect_qty' => str_replace(',', '.', trim($request->input('defect_qty'))),
            ]);
        }

        $productionType = $request->input('production_type');
        $isRegular = $productionType === 'regular';
        $request->merge($specification->normalizeInput($request->all()));
        if ($productionType === 'trial') {
            $request->merge(['id_barang' => null]);
        }

        $validatedData = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'production_type' => ['required', 'string', 'in:regular,trial'],
            'id_barang' => $isRegular ? ['required', 'string', 'exists:item_masters,id_barang'] : ['exclude'],
            'lot_production' => ['nullable', 'date'],
            'finding_date' => ['required', 'date'],
            'defect_type' => ['required', 'in:curl,deform,dirty,miss process,no bonding,orange skin,foam bantat,wrinkle/fishbone,pin hole,galer,not center,dimensi', 'string', 'max:255'],
            'defect_qty' => ['required', 'numeric', 'min:0'],
            'defect_photos' => ['nullable', 'array', 'max:10'],
            'defect_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_photos' => ['sometimes', 'array'],
            'remove_photos.*' => ['integer'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            ...($isRegular ? $specification->ignoredItemRules() : $specification->trialValidationRules()),
        ], array_merge(
            $this->imageValidationMessages(['defect_photos.*' => 'Setiap foto']),
            ['defect_photos.max' => 'Maksimal 10 foto yang dapat diunggah.']
        ));

        $itemMaster = $isRegular
            ? ItemMaster::query()->findOrFail($validatedData['id_barang'])
            : null;
        $validatedData = array_merge(
            $validatedData,
            $specification->snapshotAttributes($validatedData['production_type'], $itemMaster, $validatedData),
        );
        $photoPaths = $this->storeInternalRejectPhotos($request, $images);
        $removeIds = $validatedData['remove_photos'] ?? [];
        unset($validatedData['defect_photos'], $validatedData['remove_photos']);
        $photosToRemove = $internalReject->photos()->whereIn('id', $removeIds)->get();
        if ($photosToRemove->count() !== count($removeIds)) {
            $this->deleteInternalRejectPhotos($photoPaths, $images);
            throw ValidationException::withMessages([
                'remove_photos' => 'Foto yang dipilih tidak valid.',
            ]);
        }

        $remainingPhotos = $internalReject->photos()
            ->whereNotIn('id', $removeIds)
            ->pluck('path')
            ->all();
        $validatedData['defect_photo'] = $photoPaths[0] ?? ($remainingPhotos[0] ?? '');

        try {
            DB::transaction(function () use ($internalReject, $validatedData, $photoPaths, $photosToRemove) {
                $internalReject->update($validatedData);
                foreach ($photoPaths as $path) {
                    $internalReject->photos()->create(['path' => $path]);
                }
                $photosToRemove->each->delete();
            });
        } catch (\Throwable $exception) {
            $this->deleteInternalRejectPhotos($photoPaths, $images);
            throw $exception;
        }

        foreach ($photosToRemove as $photo) {
            $images->deleteIfUnreferenced($photo->path);
            $images->deleteThumbnailIfOriginalDeleted($photo->path);
        }

        return redirect()
            ->route('internal-reject')
            ->with('success', 'Problem Internal berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InternalReject $internalReject, ImageUploadService $images)
    {
        $paths = $internalReject->photos()->pluck('path')->push($internalReject->defect_photo)->filter()->unique();
        $internalReject->delete();
        foreach ($paths as $path) {
            $images->deleteIfUnreferenced($path);
            $images->deleteThumbnailIfOriginalDeleted($path);
        }

        return redirect()
            ->route('internal-reject')
            ->with('success', 'Problem Internal berhasil dihapus.');
    }

    private function storeInternalRejectPhotos(Request $request, ImageUploadService $images): array
    {
        $paths = [];

        try {
            foreach ($request->file('defect_photos', []) ?? [] as $photo) {
                $path = $this->storeImage($photo, 'internal-rejects', 'defect_photos.*');
                $paths[] = $path;
                $thumbnail = $images->createThumbnail($path);
                if ($thumbnail === null) {
                    throw new ImageUploadException('File foto tidak ditemukan setelah diunggah.');
                }
            }
        } catch (\Throwable $exception) {
            $this->deleteInternalRejectPhotos($paths, $images);

            if ($exception instanceof ImageUploadException) {
                throw ValidationException::withMessages([
                    'defect_photos.*' => $exception->getMessage(),
                ]);
            }

            throw $exception;
        }

        return $paths;
    }

    private function mapDataTableRow(
        InternalReject $reject,
        ImageUploadService $images,
        bool $canEdit,
        bool $canDelete,
    ): array {
        $employeeName = (string) ($reject->employee?->employee_name ?? '-');
        $employeePhoto = $reject->employee?->employee_photo;
        $employeeInitials = collect(preg_split('/\s+/', trim($employeeName)))
            ->filter()
            ->take(2)
            ->map(fn(string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('') ?: '?';

        $photoRows = $reject->photos->isNotEmpty()
            ? $reject->photos
            : collect($reject->defect_photo ? [(object) ['path' => $reject->defect_photo, 'id' => null]] : []);
        $photos = $photoRows->map(fn(object $photo): array => [
            'id' => $photo->id,
            'url' => asset('storage/' . $photo->path),
            'thumbnailUrl' => asset('storage/' . $images->thumbnailPath($photo->path)),
        ])->values();
        $photoHtml = $photos->isEmpty()
            ? '<span class="text-theme-sm text-gray-500 dark:text-gray-400">Tidak ada foto</span>'
            : '<div class="flex items-center gap-1">'
            . $photos->take(3)->map(fn(array $photo): string => $this->tablePhotoHtml($photo))->implode('')
            . ($photos->count() > 3
                ? '<span class="text-xs text-gray-500">+' . ($photos->count() - 3) . '</span>'
                : '')
            . '</div>';

        $actions = '';
        if ($canEdit) {
            $payload = json_encode([
                'id' => $reject->id,
                'id_barang' => $reject->id_barang,
                'production_type' => $reject->production_type,
                'item_customer' => $reject->itemSpecification('customer'),
                'item_model' => $reject->itemSpecification('model'),
                'item_fabric_code' => $reject->itemSpecification('fabric_code'),
                'item_fabric' => $reject->itemSpecification('fabric'),
                'item_color' => $reject->itemSpecification('color'),
                'item_ft' => $reject->itemSpecification('ft'),
                'item_foam' => $reject->itemSpecification('foam'),
                'item_backing' => $reject->itemSpecification('backing'),
                'item_wip_code' => $reject->itemSpecification('wip_code'),
                'employee_id' => $reject->employee_id,
                'lot_production' => $reject->lot_production,
                'finding_date' => $reject->finding_date,
                'defect_type' => $reject->defect_type,
                'defect_qty' => $reject->defect_qty,
                'defect_photo' => $reject->defect_photo,
                'notes' => $reject->notes,
                'photos' => $photos,
            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
            $actions .= '<button type="button" data-datatable-edit-event="open-update-internal-reject"'
                . ' data-datatable-edit-payload="' . e($payload) . '"'
                . ' aria-label="Edit ' . e($employeeName) . '"'
                . ' class="bg-warning-500 shadow-theme-xs hover:bg-warning-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">'
                . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M19.3028 3.7801C18.4241 2.90142 16.9995 2.90142 16.1208 3.7801L14.3498 5.5511C14.3442 5.55633 14.3387 5.56166 14.3333 5.5671C14.3279 5.57253 14.3225 5.57803 14.3173 5.58359L5.83373 14.0672C5.57259 14.3283 5.37974 14.6497 5.27221 15.003L4.05205 19.0121C3.9714 19.2771 4.04336 19.565 4.23922 19.7608C4.43508 19.9567 4.72294 20.0287 4.98792 19.948L8.99703 18.7279C9.35035 18.6203 9.67176 18.4275 9.93291 18.1663L20.22 7.87928C21.0986 7.0006 21.0986 5.57598 20.22 4.6973L19.3028 3.7801ZM14.8639 7.15833L6.89439 15.1278C6.80735 15.2149 6.74306 15.322 6.70722 15.4398L5.8965 18.1036L8.56029 17.2928C8.67806 17.257 8.7852 17.1927 8.87225 17.1057L16.8417 9.13619L14.8639 7.15833ZM17.9024 8.07553L19.1593 6.81862C19.4522 6.52572 19.4522 6.05085 19.1593 5.75796L18.2421 4.84076C17.9492 4.54787 17.4743 4.54787 17.1814 4.84076L15.9245 6.09767L17.9024 8.07553Z" fill="#ffffff" /></svg>'
                . '</button>';
        }
        if ($canDelete) {
            $actions .= $canEdit ? ' ' : '';
            $actions .= '<form action="' . e(route('internal-reject.destroy', $reject->id)) . '" method="POST" class="inline-block">'
                . '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">'
                . '<input type="hidden" name="_method" value="DELETE">'
                . '<button type="submit" class="bg-error-500 shadow-theme-xs hover:bg-error-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition" aria-label="Hapus Internal Reject">'
                . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M5 7l1 14h12l1-14M9 7V4h6v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>'
                . '</button></form>';
        }

        return [
            'number' => '',
            'lot_production' => e((string) ($reject->lot_production ?? '')),
            'finding_date' => e((string) $reject->finding_date),
            'employee' => '<div class="flex items-center gap-3"><div class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">'
                . '<span>' . e($employeeInitials) . '</span>'
                . ($employeePhoto
                    ? '<img src="' . e(asset('storage/' . $employeePhoto)) . '" alt="' . e($employeeName) . '" width="40" height="40" loading="lazy" decoding="async" onerror="this.remove()" class="absolute inset-0 h-full w-full object-cover">'
                    : '')
                . '</div><p class="text-theme-sm text-gray-800 dark:text-white/90">' . e($employeeName) . '</p></div>',
            'id_barang' => e((string) ($reject->id_barang ?? '-')),
            'production_type' => '<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium '
                .($reject->production_type === 'trial'
                    ? 'bg-warning-50 text-warning-700 dark:bg-warning-500/15 dark:text-warning-400'
                    : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300')
                .'">'.e(ucfirst($reject->production_type ?? 'regular')).'</span>',
            'customer' => e($reject->itemSpecification('customer') ?? '-'),
            'model' => e($reject->itemSpecification('model') ?? '-'),
            'fabric' => e($reject->itemSpecification('fabric') ?? '-'),
            'defect_type' => e((string) $reject->defect_type),
            'defect_qty' => e((string) $reject->defect_qty),
            'photos' => $photoHtml,
            'actions' => $actions,
        ];
    }

    private function tablePhotoHtml(array $photo): string
    {
        return '<a href="' . e($photo['url']) . '" target="_blank" rel="noopener"'
            . ' aria-label="Buka foto defect asli di tab baru"'
            . ' class="relative block h-14 w-14 shrink-0 animate-pulse overflow-hidden rounded-lg bg-gray-200 dark:bg-gray-700">'
            . '<img src="' . e($photo['thumbnailUrl']) . '" alt="Foto defect" width="56" height="56" loading="lazy" decoding="async"'
            . ' onload="this.parentElement.classList.remove(\'animate-pulse\')"'
            . ' onerror="if(!this.dataset.originalFallback){this.dataset.originalFallback=\'true\';this.src=this.parentElement.href}else{this.hidden=true;this.parentElement.classList.remove(\'animate-pulse\');this.nextElementSibling.hidden=false}"'
            . ' class="h-full w-full object-cover">'
            . '<span hidden class="absolute inset-0 flex items-center justify-center px-1 text-center text-[9px] text-gray-600 dark:text-gray-300">Gambar tidak tersedia</span>'
            . '</a>';
    }

    private function deleteInternalRejectPhotos(array $paths, ImageUploadService $images): void
    {
        foreach ($paths as $path) {
            $images->deleteIfUnreferenced($path);
            $images->deleteThumbnailIfOriginalDeleted($path);
        }
    }
}
