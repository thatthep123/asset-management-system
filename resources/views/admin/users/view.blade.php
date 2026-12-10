@extends('admin.users.main', ['title' => 'รายละเอียดผู้ใช้งาน'])
@section('header')
    <h1 class="text-2xl font-bold">รายละเอียดผู้ใช้งาน</h1>
@endsection
@section('content')
    <div class="space-y-6">
        <section class="card card-body space-y-2">
            <h2 class="text-xl font-semibold break-words">{{ $user->name }}</h2>
            <p class="break-words">{{ $user->email }}</p>
            <p>สิทธิ์: {{ $user->isAdmin() ? 'เจ้าหน้าที่พัสดุ (Admin)' : 'พนักงานทั่วไป' }}</p>
            <p>สถานะบัญชี: {{ $user->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}</p>
            <div class="flex flex-wrap gap-3 py-2">
                @can('update', $user)
                    <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-primary">แก้ไขผู้ใช้งาน</a>
                @endcan
                @can('setActive', $user)
                    <form method="POST" action="{{ route('admin.users.active', $user) }}">
                        @csrf
                        <input type="hidden" name="is_active" value="{{ $user->is_active ? '0' : '1' }}">
                        <button class="btn btn-outline" type="submit">{{ $user->is_active ? 'ปิดใช้งานบัญชี' : 'เปิดใช้งานบัญชี' }}</button>
                    </form>
                @endcan
            </div>
            <p>วันที่สมัคร: {{ $user->created_at->format('d/m/Y') }}</p>
            <a href="{{ session('bookmarks.users', route('admin.users.index')) }}" class="btn btn-outline">กลับรายการผู้ใช้งาน</a>
        </section>
        <section class="card card-body">
            <h2 class="mb-4 text-lg font-semibold">ประวัติการยืม {{ $records->total() }} รายการ</h2>
            @forelse ($records as $record)
                <div class="border-b border-slate-200 py-3">
                    <p class="font-semibold">{{ $record->asset?->name ?? 'ไม่มีข้อมูลครุภัณฑ์' }}</p>
                    <p class="text-sm text-slate-600">วันที่ยืม {{ $record->borrow_date->format('d/m/Y') }} · กำหนดคืน {{ $record->expected_return_date->format('d/m/Y') }}</p>
                    <p class="text-sm">{{ $record->isOverdue() ? 'เกินกำหนดคืน' : (['pending' => 'รออนุมัติ', 'approved' => 'กำลังยืม', 'returned' => 'คืนแล้ว', 'rejected' => 'ไม่อนุมัติ'][$record->status] ?? $record->status) }}</p>
                </div>
            @empty
                <p class="text-slate-600">ยังไม่มีประวัติการยืม</p>
            @endforelse
            {{ $records->links() }}
        </section>
    </div>
@endsection
