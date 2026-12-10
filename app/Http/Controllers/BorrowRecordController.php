<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\BorrowRecord;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Psr\Http\Message\ServerRequestInterface;

class BorrowRecordController extends Controller
{
    /**
     * Admin view: Listing of all borrow records.
     */
    public function list(ServerRequestInterface $request): View
    {
        $queryParams = Validator::make($request->getQueryParams(), ['status' => ['nullable', 'in:pending,approved,returned,rejected']])->validate();
        Gate::authorize('viewAny', BorrowRecord::class);

        $query = BorrowRecord::with(['user', 'asset.category'])->latest();

        if (filled($queryParams['status'] ?? null)) {
            $query->where('status', ($queryParams['status'] ?? null));
        }

        $records = $query->paginate(10)->withQueryString();

        return view('borrows.list', compact('records'));
    }

    /**
     * User view: Listing of logged-in user's borrow records.
     */
    public function myList(): View
    {
        $records = BorrowRecord::with(['asset.category'])
            ->where('user_id', Auth::id())
            ->latest()
            ->paginate(10);

        $returnReminders = BorrowRecord::with('asset')
            ->where('user_id', Auth::id())
            ->where('status', 'approved')
            ->whereBetween('expected_return_date', [today(), today()->addDays(3)])
            ->orderBy('expected_return_date')
            ->get();

        $overdueRecords = BorrowRecord::with('asset')
            ->where('user_id', Auth::id())
            ->where('status', 'approved')
            ->where('expected_return_date', '<', today()->toDateString())
            ->orderBy('expected_return_date')
            ->get();

        return view('borrows.my-list', compact('records', 'returnReminders', 'overdueRecords'));
    }

    /**
     * Show form to request borrow an asset.
     */
    public function showCreateForm(Asset $asset): View|RedirectResponse
    {
        Gate::authorize('borrow', $asset);

        if (! $asset->isAvailable()) {
            return redirect()->route('assets.show', $asset->id)
                ->with('error', "ครุภัณฑ์ '{$asset->name}' ไม่พร้อมให้ยืมในขณะนี้");
        }

        if ($asset->borrowRecords()->whereIn('status', ['pending', 'approved'])->exists()) {
            return redirect()->route('assets.show', $asset->id)
                ->with('error', "ครุภัณฑ์ '{$asset->name}' มีคำขอยืมหรือรายการยืมที่ยังไม่ปิดอยู่แล้ว");
        }

        return view('borrows.create-form', compact('asset'));
    }

    /**
     * Store a newly created borrow request.
     */
    public function create(ServerRequestInterface $request, Asset $asset): RedirectResponse
    {
        $input = $request->getParsedBody() ?? [];
        Gate::authorize('borrow', $asset);

        $validated = Validator::make($input, [
            'borrow_date' => 'required|date|after_or_equal:today',
            'expected_return_date' => 'required|date|after_or_equal:borrow_date',
            'note' => 'nullable|string|max:1000',
        ], [
            'borrow_date.required' => 'กรุณาระบุวันที่เริ่มยืม',
            'borrow_date.after_or_equal' => 'วันที่เริ่มยืมต้องเป็นวันนี้หรือในอนาคต',
            'expected_return_date.required' => 'กรุณาระบุกำหนดวันที่ส่งคืน',
            'expected_return_date.after_or_equal' => 'กำหนดวันที่ส่งคืนต้องไม่ก่อนวันที่เริ่มยืม',
        ])->validate();

        if (! $asset->isAvailable()) {
            return redirect()->route('assets.show', $asset->id)->with('error', 'ครุภัณฑ์นี้ไม่พร้อมให้ยืมในขณะนี้');
        }

        $hasOpenRequest = $asset->borrowRecords()
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($hasOpenRequest) {
            return redirect()->route('assets.show', $asset->id)->with('error', 'ครุภัณฑ์นี้มีคำขอยืมหรือรายการยืมที่ยังไม่ปิดอยู่แล้ว');
        }

        try {
            $asset->borrowRecords()->create($validated + [
                'user_id' => Auth::id(),
                'status' => 'pending',
            ]);

            return redirect()->to(session('bookmarks.my_borrows', route('borrows.my')))
                ->with('success', "ยื่นคำร้องขอยืมครุภัณฑ์ '{$asset->name}' เรียบร้อยแล้ว กรุณารอเจ้าหน้าที่ตรวจสอบ");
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

    /**
     * Admin approves the borrow request (Updates status & marks asset borrowed).
     */
    public function approve(BorrowRecord $borrowRecord): RedirectResponse
    {
        Gate::authorize('approve', $borrowRecord);

        if ($borrowRecord->status !== 'pending') {
            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('error', 'คำขอนี้ไม่ได้อยู่ในสถานะรอการอนุมัติ');
        }

        $asset = $borrowRecord->asset;

        if (! $asset->isAvailable()) {
            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('error', 'ครุภัณฑ์นี้ไม่พร้อมให้ยืมแล้ว กรุณาตรวจสอบสถานะก่อนอนุมัติ');
        }

        try {
            $borrowRecord->update(['status' => 'approved']);
            $asset->update(['status' => 'borrowed']);

            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('success', "อนุมัติคำขอยืมครุภัณฑ์ '{$asset->name}' ให้กับ {$borrowRecord->user->name} เรียบร้อยแล้ว");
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

    /**
     * Admin rejects the borrow request.
     */
    public function reject(ServerRequestInterface $request, BorrowRecord $borrowRecord): RedirectResponse
    {
        Gate::authorize('reject', $borrowRecord);

        if ($borrowRecord->status !== 'pending') {
            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('error', 'คำขอนี้ไม่ได้อยู่ในสถานะรอการอนุมัติ');
        }

        try {
            $borrowRecord->update(['status' => 'rejected']);

            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('success', 'ปฏิเสธคำขอยืมครุภัณฑ์เรียบร้อยแล้ว');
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

    /**
     * Admin marks asset as returned (Updates status & restores asset to available).
     */
    public function returnAsset(BorrowRecord $borrowRecord): RedirectResponse
    {
        Gate::authorize('return', $borrowRecord);

        if ($borrowRecord->status !== 'approved') {
            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('error', 'รายการนี้ไม่ได้อยู่ในสถานะกำลังถูกยืม');
        }

        $asset = $borrowRecord->asset;

        if ($asset->status !== 'borrowed') {
            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('error', 'สถานะครุภัณฑ์ไม่ตรงกับรายการยืม กรุณาตรวจสอบข้อมูลก่อนบันทึกรับคืน');
        }

        try {
            $borrowRecord->update([
                'status' => 'returned',
                'actual_return_date' => now()->toDateString(),
            ]);

            $hasOtherActiveLoans = $asset->borrowRecords()->where('status', 'approved')->exists();
            $asset->update(['status' => $hasOtherActiveLoans ? 'borrowed' : 'available']);

            return redirect()->to(session('bookmarks.borrows', route('admin.borrows.index')))
                ->with('success', "บันทึกรับคืนครุภัณฑ์ '{$asset->name}' เรียบร้อยแล้ว");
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

    /**
     * User cancels their own pending borrow request.
     */
    public function delete(BorrowRecord $borrowRecord): RedirectResponse
    {
        Gate::authorize('cancel', $borrowRecord);

        if ($borrowRecord->status !== 'pending') {
            return redirect()->to(session('bookmarks.my_borrows', route('borrows.my')))
                ->with('error', 'สามารถยกเลิกได้เฉพาะคำขอที่อยู่ในสถานะรอดำเนินการเท่านั้น');
        }

        try {
            $borrowRecord->delete();

            return redirect()->to(session('bookmarks.my_borrows', route('borrows.my')))
                ->with('success', 'ยกเลิกคำขอยืมครุภัณฑ์เรียบร้อยแล้ว');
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
