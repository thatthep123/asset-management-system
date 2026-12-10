@extends('admin.users.main', ['title' => 'แก้ไขผู้ใช้งาน'])
@section('header')
    <h1 class="text-2xl font-bold">แก้ไขผู้ใช้งาน</h1>
@endsection
@section('content')
    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="card card-body mx-auto max-w-2xl space-y-5">
        @csrf

        <p class="text-sm text-slate-600">แก้ไขข้อมูลและสิทธิ์ของผู้ใช้งาน โดยเก็บประวัติการยืมเดิมไว้</p>
        <div>
            <label for="name" class="form-label">ชื่อผู้ใช้งาน</label>
            <input id="name" name="name" class="form-input" value="{{ old('name', $user->name) }}" maxlength="255"
                autocomplete="name" required>
            @include('layouts.partials.field-errors', ['messages' => $errors->get('name')])
        </div>
        <div>
            <label for="email" class="form-label">อีเมล</label>
            <input id="email" type="email" class="border-gray-300 bg-gray-100 text-gray-500 rounded-md shadow-sm mt-1 block w-full cursor-not-allowed"
                value="{{ $user->email }}" disabled readonly>
        </div>
        <div>
            <label for="role" class="form-label">สิทธิ์การใช้งาน</label>
            @can('changeRole', $user)
                <select id="role" name="role" class="form-input" required>
                    <option value="user" @selected(old('role', $user->role) === 'user')>พนักงานทั่วไป</option>
                    <option value="admin" @selected(old('role', $user->role) === 'admin')>เจ้าหน้าที่พัสดุ (Admin)</option>
                </select>
            @else
                <input type="hidden" name="role" value="{{ $user->role }}">
                <p class="text-sm text-slate-600">ไม่สามารถเปลี่ยนสิทธิ์ของบัญชีตนเองได้</p>
            @endcan
            @include('layouts.partials.field-errors', ['messages' => $errors->get('role')])
        </div>
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="btn btn-primary">บันทึกการแก้ไข</button>
            <a href="{{ session('bookmarks.users', route('admin.users.index')) }}" class="btn btn-outline">ยกเลิก</a>
        </div>
    </form>
@endsection
