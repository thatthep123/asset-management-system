<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetAuditLog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Psr\Http\Message\ServerRequestInterface;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;

class AssetController extends Controller
{
    /**
     * Display a listing of the assets (Public / Catalog & Admin) aka filter.
     */
    public function list(ServerRequestInterface $request): View
    {
        $queryParams = Validator::make($request->getQueryParams(), ['search' => ['nullable', 'string', 'max:255'], 'category_id' => ['nullable', 'integer'], 'status' => ['nullable', 'in:available,borrowed,maintenance,retired']])->validate();
        $query = Asset::with('category')->latest();
        if (auth()->user()?->isAdmin()) {
            $query->with('custodian');
        }

        // ค้นหาตามคำค้น (รหัส หรือ ชื่อ)
        if (filled($queryParams['search'] ?? null)) {
            $search = ($queryParams['search'] ?? null);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('asset_code', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%");
            });
        }

        // กรองตามหมวดหมู่
        if (filled($queryParams['category_id'] ?? null)) {
            $query->where('category_id', ($queryParams['category_id'] ?? null));
        }

        // กรองตามสถานะ
        if (filled($queryParams['status'] ?? null)) {
            $query->where('status', ($queryParams['status'] ?? null));
        }

        $assets = $query->paginate(9)->withQueryString();
        $categories = Category::orderBy('name')->get();

        return view('assets.list', compact('assets', 'categories'));
    }

    /**
     * Display the specified asset details + QR Code.
     */
    public function view(Asset $asset): View
    {
        $asset->load('category');
        if (auth()->user()?->isAdmin()) {
            $asset->load(['borrowRecords.user', 'custodian', 'auditLogs.user']);
        }

        // สร้าง QR Code จาก URL หน้านี้ (Third-party library: simplesoftwareio/simple-qrcode)
        $qrCode = QrCode::size(180)
            ->color(30, 41, 59)
            ->margin(1)
            ->generate(route('assets.show', $asset->id));

        return view('assets.view', compact('asset', 'qrCode'));
    }

    /**
     * Printable QR Code sticker for physical labeling.
     */
    public function printQr(Asset $asset): View
    {
        $qrCode = QrCode::size(200)
            ->color(0, 0, 0)
            ->margin(1)
            ->generate(route('assets.show', $asset->id));

        return view('assets.print-qr', compact('asset', 'qrCode'));
    }

    /**
     * Show the form for creating a new asset (Admin only).
     */
    public function showCreateForm(): View
    {
        Gate::authorize('create', Asset::class);

        $categories = Category::orderBy('name')->get();
        $users = User::orderBy('name')->get(['id', 'name', 'email']);

        $categoryCodes = $categories->mapWithKeys(fn (Category $category) => [$category->id => $this->nextAssetCode($category)]);
        $formOptions = $this->assetFormOptions();

        return view('assets.create-form', compact('categories', 'users', 'categoryCodes', 'formOptions'));
    }

    /**
     * Store a newly created asset in storage (Admin only).
     */
    public function create(ServerRequestInterface $request): RedirectResponse
    {
        $input = $this->assetInput($request);
        Gate::authorize('create', Asset::class);

        $formOptions = $this->assetFormOptions();

        $building = ($input['building'] ?? null);
        $roomOptions = is_string($building) ? ($formOptions['locations'][$building] ?? []) : [];

        $validated = Validator::make($input, [
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:255',
            'serial_number' => 'nullable|string|max:100',
            'price' => 'required|numeric|min:0',
            'purchase_date' => 'required|date',
            'status' => 'required|in:available,maintenance,retired',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'description' => 'nullable|string|max:2000',
            'department' => ['nullable', 'string', 'max:150', Rule::in($formOptions['departments'])],
            'building' => ['nullable', 'string', 'max:150', Rule::in(array_keys($formOptions['locations']))],
            'room' => ['nullable', 'string', 'max:100', Rule::in($roomOptions)],
            'custodian_user_id' => 'nullable|exists:users,id',
        ], [
            'category_id.required' => 'กรุณาเลือกหมวดหมู่ครุภัณฑ์',
            'department.in' => 'กรุณาเลือกหน่วยงานจากรายการ',
            'building.in' => 'กรุณาเลือกอาคารจากรายการ',
            'room.in' => 'กรุณาเลือกห้องที่อยู่ในอาคารที่เลือก',
            'name.required' => 'กรุณาระบุชื่อครุภัณฑ์',
            'price.required' => 'กรุณาระบุราคาครุภัณฑ์',
            'purchase_date.required' => 'กรุณาระบุวันที่จัดซื้อ/ได้มา',
        ])->validate();

        if (isset($input['image'])) {
            $path = $input['image']->store('assets', 'public');
            $validated['image'] = $path;
        }

        try {
            $category = Category::findOrFail($validated['category_id']);
            $asset = Asset::create($validated + ['asset_code' => $this->nextAssetCode($category)]);
            AssetAuditLog::create([
                'asset_id' => $asset->id,
                'user_id' => auth()->user()->id,
                'action' => 'created',
                'new_values' => $asset->only(['asset_code', 'name', 'department', 'building', 'room', 'custodian_user_id']),
            ]);

            return redirect()->route('assets.show', $asset->id)
                ->with('success', "เพิ่มครุภัณฑ์ '{$asset->name}' รหัส {$asset->asset_code} เข้าสู่ระบบสำเร็จแล้ว");
        } catch (QueryException $excp) {
            if (isset($validated['image'])) {
                Storage::disk('public')->delete($validated['image']);
            }

            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            if (isset($validated['image'])) {
                Storage::disk('public')->delete($validated['image']);
            }

            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }

    private function assetInput(ServerRequestInterface $request): array
    {
        $input = $request->getParsedBody() ?? [];
        $file = (new HttpFoundationFactory)->createRequest($request)->files->get('image');
        if ($file !== null) {
            $input['image'] = UploadedFile::createFromBase($file, true);
        }

        return $input;
    }

    private function nextAssetCode(Category $category): string
    {
        $prefix = $category->code.'-'.now()->year.'-';
        $max = 0;
        foreach (Asset::where('asset_code', 'like', $prefix.'%')->pluck('asset_code') as $code) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/D', $code, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $prefix.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    private function assetFormOptions(): array
    {
        $departments = config('asset_form.departments', []);
        $locations = config('asset_form.locations', []);
        foreach (Asset::select('department', 'building', 'room')->distinct()->get() as $asset) {
            if ($asset->department) {
                $departments[] = $asset->department;
            }
            if ($asset->building) {
                $locations[$asset->building] ??= [];
                if ($asset->room) {
                    $locations[$asset->building][] = $asset->room;
                }
            }
        }
        foreach ($locations as &$rooms) {
            $rooms = array_values(array_unique($rooms));
        }

        return ['departments' => array_values(array_unique($departments)), 'locations' => $locations];
    }

    /**
     * Show the form for editing the specified asset (Admin only).
     */
    public function showUpdateForm(Asset $asset): View
    {
        Gate::authorize('update', $asset);

        $categories = Category::orderBy('name')->get();
        $users = User::orderBy('name')->get(['id', 'name', 'email']);
        $hasActiveLoan = $asset->borrowRecords()->where('status', 'approved')->exists();

        return view('assets.update-form', compact('asset', 'categories', 'hasActiveLoan', 'users'));
    }

    /**
     * Update the specified asset in storage (Admin only).
     */
    public function update(ServerRequestInterface $request, Asset $asset): RedirectResponse
    {
        $input = $this->assetInput($request);
        Gate::authorize('update', $asset);

        $hasActiveLoan = $asset->borrowRecords()->where('status', 'approved')->exists();
        $allowedStatuses = $hasActiveLoan
            ? 'in:borrowed'
            : 'in:available,maintenance,retired';

        $validated = Validator::make($input, [
            'category_id' => 'required|exists:categories,id',
            'asset_code' => 'required|string|max:50|unique:assets,asset_code,'.$asset->id,
            'name' => 'required|string|max:255',
            'serial_number' => 'nullable|string|max:100',
            'price' => 'required|numeric|min:0',
            'purchase_date' => 'required|date',
            'status' => ['required', $allowedStatuses],
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'description' => 'nullable|string|max:2000',
            'department' => 'nullable|string|max:150',
            'building' => 'nullable|string|max:150',
            'room' => 'nullable|string|max:100',
            'custodian_user_id' => 'nullable|exists:users,id',
        ], [
            'category_id.required' => 'กรุณาเลือกหมวดหมู่ครุภัณฑ์',
            'asset_code.required' => 'กรุณาระบุรหัสครุภัณฑ์',
            'asset_code.unique' => 'รหัสครุภัณฑ์นี้ถูกใช้งานแล้ว',
            'name.required' => 'กรุณาระบุชื่อครุภัณฑ์',
            'price.required' => 'กรุณาระบุราคาครุภัณฑ์',
            'purchase_date.required' => 'กรุณาระบุวันที่จัดซื้อ/ได้มา',
        ])->validate();

        $oldImage = $asset->image;
        $newImage = isset($input['image']) ? $input['image']->store('assets', 'public') : null;
        if ($newImage !== null) {
            $validated['image'] = $newImage;
        }
        try {
            $hasActiveLoan = $asset->borrowRecords()->where('status', 'approved')->exists();
            Validator::make($validated, ['status' => ['required', $hasActiveLoan ? 'in:borrowed' : 'in:available,maintenance,retired']])->validate();
            $trackedFields = ['category_id', 'asset_code', 'name', 'serial_number', 'price', 'purchase_date', 'status', 'department', 'building', 'room', 'custodian_user_id', 'image', 'description'];
            $oldValues = $asset->only($trackedFields);
            $asset->update($validated);
            $changedValues = array_intersect_key($asset->getChanges(), array_flip($trackedFields));
            if ($changedValues !== []) {
                AssetAuditLog::create([
                    'asset_id' => $asset->id, 'user_id' => auth()->id(), 'action' => 'updated',
                    'old_values' => array_intersect_key($oldValues, $changedValues), 'new_values' => $changedValues,
                ]);
            }

            if ($newImage && $oldImage && $oldImage !== $newImage) {
                Storage::disk('public')->delete($oldImage);
            }

            return redirect()->route('assets.show', $asset->id)
                ->with('success', "อัปเดตข้อมูลครุภัณฑ์ '{$validated['name']}' เรียบร้อยแล้ว");
        } catch (QueryException $excp) {
            if ($newImage) {
                Storage::disk('public')->delete($newImage);
            }

            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            if ($newImage) {
                Storage::disk('public')->delete($newImage);
            }

            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }

    /**
     * Remove the specified asset from storage (Admin only).
     */
    public function delete(Asset $asset): RedirectResponse
    {
        Gate::authorize('delete', $asset);
        // ตรวจสอบว่าครุภัณฑ์ถูกยืมอยู่หรือไม่
        if ($asset->status === 'borrowed') {
            return redirect()->to(session('bookmarks.assets', route('assets.index')))
                ->with('error', "ไม่สามารถลบครุภัณฑ์ '{$asset->name}' ได้ เนื่องจากอยู่ในสถานะ 'ถูกยืมใช้งาน'");
        }

        if ($asset->borrowRecords()->exists()) {
            return redirect()->to(session('bookmarks.assets', route('assets.index')))
                ->with('error', "ไม่สามารถลบครุภัณฑ์ '{$asset->name}' ได้ เนื่องจากมีประวัติการยืม-คืนผูกอยู่");
        }

        try {
            $name = $asset->name;
            $image = $asset->image;
            $asset->delete();
            if ($image) {
                Storage::disk('public')->delete($image);
            }

            return redirect()->to(session('bookmarks.assets', route('assets.index')))
                ->with('success', "ลบรายการครุภัณฑ์ '{$name}' เรียบร้อยแล้ว");
        } catch (QueryException $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }
}
