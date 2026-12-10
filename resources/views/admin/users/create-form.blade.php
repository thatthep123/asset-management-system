@extends('admin.users.main', ['title' => 'เพิ่มผู้ใช้งาน'])
@section('header')
    <h1 class="text-2xl font-bold">เพิ่มผู้ใช้งาน</h1>
@endsection
@section('content')
    <form method="POST" action="{{ route('admin.users.store') }}" class="card card-body mx-auto max-w-2xl space-y-5">
        @csrf
        <p class="text-sm text-slate-600">สร้างบัญชีและกำหนดสิทธิ์สำหรับผู้ใช้งานในองค์กร</p>
        <div>
            <label for="name" class="form-label">ชื่อผู้ใช้งาน</label>
            <input id="name" name="name" class="form-input" value="{{ old('name') }}" maxlength="255" autocomplete="name" required>
            @include('layouts.partials.field-errors', ['messages' => $errors->get('name')])
        </div>
        <div>
            <label for="email" class="form-label">อีเมล</label>
            <input id="email" name="email" type="email" class="form-input" value="{{ old('email') }}" maxlength="255" autocomplete="email" required>
            @include('layouts.partials.field-errors', ['messages' => $errors->get('email')])
        </div>
        <div>
            <label for="role" class="form-label">สิทธิ์การใช้งาน</label>
            <select id="role" name="role" class="form-input" required>
                <option value="user" @selected(old('role', 'user') === 'user')>พนักงานทั่วไป</option>
                <option value="admin" @selected(old('role') === 'admin')>เจ้าหน้าที่พัสดุ (Admin)</option>
            </select>
            @include('layouts.partials.field-errors', ['messages' => $errors->get('role')])
        </div>
        <div>
            <label for="password" class="form-label">รหัสผ่าน (อย่างน้อย 8 ตัวอักษร)</label>
            <input id="password" name="password" type="password" class="form-input" minlength="8" autocomplete="new-password" required>
            @include('layouts.partials.field-errors', ['messages' => $errors->get('password')])
        </div>
        <div>
            <label for="password_confirmation" class="form-label">ยืนยันรหัสผ่าน</label>
            <input id="password_confirmation" name="password_confirmation" type="password" class="form-input" minlength="8" autocomplete="new-password" required>
        </div>
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="btn btn-primary">สร้างบัญชีผู้ใช้งาน</button>
            <a href="{{ session('bookmarks.users', route('admin.users.index')) }}" class="btn btn-outline">ยกเลิก</a>
        </div>
    </form>
@endsection
