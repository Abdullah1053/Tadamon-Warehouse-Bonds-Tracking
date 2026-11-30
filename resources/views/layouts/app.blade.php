<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Warehouse Bond System</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 font-sans">
  <nav class="bg-blue-600 p-3 sm:p-4 text-white shadow-lg mb-6 sm:mb-8">
    <div class="container mx-auto flex flex-wrap justify-between items-center gap-3">
        <div class="flex flex-wrap items-center gap-4 sm:gap-8">
            <h1 class="font-bold text-lg sm:text-xl tracking-tight">WAREHOUSE PRO</h1>
            <div class="flex flex-wrap gap-3 sm:gap-4 text-xs sm:text-sm font-medium">
                <a href="{{ route('dashboard') }}" class="hover:text-blue-200 transition {{ request()->routeIs('dashboard') ? 'text-white font-semibold underline underline-offset-4' : 'text-blue-100' }}">Stacking Dashboard</a>
                <a href="{{ route('bonds.index') }}" class="hover:text-blue-200 transition {{ request()->routeIs('bonds.index') ? 'text-white font-semibold underline underline-offset-4' : 'text-blue-100' }}">Bonds Archive</a>
                <a href="{{ route('bonds.inspect') }}" class="hover:text-blue-200 transition {{ request()->routeIs('bonds.inspect') ? 'text-white font-semibold underline underline-offset-4' : 'text-blue-100' }}">🔍 Inspect Bond</a>
                <a href="{{ route('bonds.uploadImagesView') }}" class="hover:text-blue-200 transition {{ request()->routeIs('bonds.uploadImagesView') ? 'text-white font-semibold underline underline-offset-4' : 'text-blue-100' }}">Upload Images</a>
                <a href="{{ route('receivers.normalize') }}" class="hover:text-blue-200 transition {{ request()->routeIs('receivers.*') ? 'text-white font-semibold underline underline-offset-4' : 'text-blue-100' }}">Normalize Receivers</a>
                <a href="{{ route('stacks.previewAuditReport') }}" target="_blank" class="hover:text-blue-200 transition text-blue-100 flex items-center gap-1"><span>📊</span><span>Audit Report (PDF)</span></a>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('bonds.create', ['type' => 'receipt']) }}" class="inline-flex items-center gap-1.5 bg-blue-700 hover:bg-blue-800 text-white px-3.5 py-2 rounded-lg shadow-sm text-xs font-bold transition border border-blue-500">
                <span>📥</span>
                <span>+ سند استلام مواد</span>
            </a>
            <a href="{{ route('bonds.createDisbursement') }}" class="inline-flex items-center gap-1.5 bg-purple-600 hover:bg-purple-700 text-white px-3.5 py-2 rounded-lg shadow-sm text-xs font-bold transition border border-purple-400">
                <span>📤</span>
                <span>+ سند صرف مواد</span>
            </a>
        </div>
    </div>
</nav>
    <div class="container mx-auto px-4">
        @if(session('error'))
            <div class="mb-4 bg-red-50 border-r-4 border-red-500 text-red-800 p-4 rounded-lg shadow-sm flex items-center justify-between" dir="rtl">
                <div>
                    <strong class="font-bold">تنبيه: </strong>
                    <span>{{ session('error') }}</span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700 font-bold text-lg">&times;</button>
            </div>
        @endif
        @if(session('success'))
            <div class="mb-4 bg-green-50 border-r-4 border-green-500 text-green-800 p-4 rounded-lg shadow-sm flex items-center justify-between" dir="rtl">
                <div>
                    <strong class="font-bold">نجاح: </strong>
                    <span>{{ session('success') }}</span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-green-500 hover:text-green-700 font-bold text-lg">&times;</button>
            </div>
        @endif
        @if(session('info'))
            <div class="mb-4 bg-blue-50 border-r-4 border-blue-500 text-blue-800 p-4 rounded-lg shadow-sm flex items-center justify-between" dir="rtl">
                <div>
                    <strong class="font-bold">معلومة: </strong>
                    <span>{{ session('info') }}</span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-blue-500 hover:text-blue-700 font-bold text-lg">&times;</button>
            </div>
        @endif
        @yield('content')
    </div>
</body>
</html>