<nav class="app-navbar">
    <div class="nav-container mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        {{-- ฝั่งซ้าย: เมนูหลัก --}}
        <div class="nav-tabs flex min-w-0 flex-1 items-center gap-1 overflow-x-auto py-2 [scrollbar-width:thin]"
            role="navigation" aria-label="เมนูหลัก">
            @php
                $navigationItems = [
                    ['route' => 'assets.index', 'pattern' => 'assets.index', 'label' => 'แคตตาล็อกครุภัณฑ์'],
                ];
                if (Auth::user()?->isAdmin()) {
                    $navigationItems = array_merge($navigationItems, [
                        ['route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'label' => 'ภาพรวมระบบ'],
                        ['route' => 'categories.index', 'pattern' => 'categories.*', 'label' => 'จัดการหมวดหมู่'],
                        ['route' => 'admin.borrows.index', 'pattern' => 'admin.borrows.*', 'label' => 'ยืม-คืน'],
                        [
                            'route' => 'admin.users.index',
                            'pattern' => 'admin.users.*',
                            'label' => 'จัดการผู้ใช้งาน',
                        ],
                    ]);
                } elseif (Auth::check()) {
                    $navigationItems[] = [
                        'route' => 'borrows.my',
                        'pattern' => 'borrows.my',
                        'label' => 'ประวัติการยืม',
                    ];
                }
            @endphp

            @foreach ($navigationItems as $item)
                @php
                    $isActive =
                        request()->routeIs($item['pattern']) ||
                        ($item['route'] === 'assets.index' && request()->routeIs('assets.show'));
                @endphp
                <a href="{{ route($item['route']) }}" @class([
                    'nav-tab-item inline-flex min-h-10 shrink-0 items-center whitespace-nowrap rounded-lg px-3 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-1',
                    'active bg-white text-indigo-700 shadow-sm ring-1 ring-slate-200' => $isActive,
                    'text-slate-600 hover:bg-white hover:text-slate-900' => !$isActive,
                ])
                    @if ($isActive) aria-current="page" @endif>
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>

        {{-- ฝั่งขวา: ส่วนผู้ใช้ (Profile / Login / Register) --}}
        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            @auth
                @if (Auth::user()->isAdmin())
                    <span
                        class="hidden rounded-full bg-violet-50 px-3 py-1 text-xs font-semibold text-violet-800 ring-1 ring-violet-200 md:inline-flex">เจ้าหน้าที่พัสดุ</span>
                @else
                    <span
                        class="hidden rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-800 ring-1 ring-sky-200 md:inline-flex">พนักงาน</span>
                @endif
                @include('layouts.partials.account-menu')
            @else
                <a href="{{ route('login') }}"
                    class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">เข้าสู่ระบบ</a>
                <a href="{{ route('register') }}"
                    class="inline-flex min-h-10 items-center rounded-xl bg-indigo-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700">ลงทะเบียน</a>
            @endauth
        </div>
    </div>
</nav>
