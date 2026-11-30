<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>فحص السندات | Bond Inspection</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 font-sans min-h-screen flex flex-col">
    <!-- Standalone Minimal Header (No Core Website Navigation) -->
    <header class="bg-slate-900 text-white shadow-md">
        <div class="max-w-6xl mx-auto px-4 py-3.5 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="text-xl sm:text-2xl">🔍</span>
                <div>
                    <h1 class="font-bold text-base sm:text-lg leading-tight">نظام فحص السندات</h1>
                    <p class="text-[11px] sm:text-xs text-slate-300">Bond Inspection Portal (Read-Only)</p>
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5 bg-slate-800 border border-slate-700 text-slate-200 px-3 py-1 rounded-full text-[11px] sm:text-xs font-semibold">
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                عرض فقط
            </span>
        </div>
    </header>

    <main class="flex-1 w-full max-w-6xl mx-auto px-3 sm:px-4 py-5 sm:py-8">
        <!-- Search Bar -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4 sm:p-6 mb-5">
            <p class="text-xs sm:text-sm text-gray-600 mb-3">أدخل الرقم التسلسلي للسند لعرض تفاصيله والدفتر المرتبط به وجميع السندات المتعلقة به في نفس الصفحة.</p>

            <form id="inspectForm" class="flex flex-col sm:flex-row gap-2.5">
                <div class="relative flex-1">
                    <input
                        type="text"
                        id="serialInput"
                        name="serial"
                        value="{{ $initialSerial }}"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="أدخل الرقم التسلسلي للسند (مثال: 851 أو 028502)..."
                        class="w-full rounded-xl border-2 border-gray-200 focus:border-blue-500 focus:ring-4 focus:ring-blue-100 px-4 py-3 text-base sm:text-lg font-mono font-semibold text-gray-900 placeholder-gray-400 outline-none transition"
                    >
                    <button
                        type="button"
                        id="clearBtn"
                        class="hidden absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 text-xl font-bold px-2"
                        title="مسح"
                    >&times;</button>
                </div>
                <button
                    type="submit"
                    id="searchBtn"
                    class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white font-bold px-6 py-3 rounded-xl shadow-sm transition flex items-center justify-center gap-2 text-base"
                >
                    <span>فحص السند</span>
                    <span>🔎</span>
                </button>
            </form>

            <!-- Multiple matches switcher -->
            <div id="matchesSwitcher" class="hidden mt-4 pt-3 border-t border-gray-100">
                <p class="text-xs font-bold text-gray-500 mb-2">تم العثور على أكثر من سند بهذا الرقم، اختر السند المطلوب:</p>
                <div id="matchesList" class="flex flex-wrap gap-2"></div>
            </div>
        </div>

        <!-- Loading Indicator -->
        <div id="loadingState" class="hidden bg-white rounded-2xl border border-gray-200 p-10 text-center mb-5">
            <div class="inline-block w-8 h-8 border-4 border-blue-600 border-t-transparent rounded-full animate-spin mb-3"></div>
            <p class="text-sm font-semibold text-gray-600">جاري البحث وجلب بيانات السند...</p>
        </div>

        <!-- Empty / Initial State -->
        <div id="emptyState" class="bg-white rounded-2xl border border-dashed border-gray-300 p-8 sm:p-12 text-center mb-5">
            <div class="text-4xl mb-3">📄</div>
            <h2 class="text-base sm:text-lg font-bold text-gray-800 mb-1">ابدأ بإدخال رقم السند</h2>
            <p class="text-xs sm:text-sm text-gray-500">يمكنك كتابة الرقم مع أو بدون أصفار بادئة (مثل <span class="font-mono bg-gray-100 px-1.5 py-0.5 rounded">851</span> أو <span class="font-mono bg-gray-100 px-1.5 py-0.5 rounded">00851</span>).</p>
        </div>

        <!-- Not Found / Error State -->
        <div id="notFoundState" class="hidden bg-red-50 border border-red-200 rounded-2xl p-6 text-center mb-5">
            <div class="text-3xl mb-2">⚠️</div>
            <p id="notFoundMsg" class="text-sm sm:text-base font-bold text-red-800"></p>
        </div>

        <!-- Inspection Results -->
        <div id="resultContainer" class="hidden space-y-5">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

                <!-- Left/Top Column (lg: 7 cols): Selected Bond Inspector -->
                <div class="lg:col-span-7 space-y-4">
                    <!-- Stack Context Card -->
                    <div id="stackBanner" class="rounded-2xl border p-4 shadow-sm"></div>

                    <!-- Bond Card (Read-Only) -->
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="p-4 sm:p-5 border-b border-gray-100 bg-gray-50/70 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span id="bondTypeIcon" class="text-2xl sm:text-3xl"></span>
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-lg sm:text-2xl font-extrabold font-mono text-gray-900">№ <span id="bondSerial"></span></span>
                                        <span id="bondStatusBadge" class="px-2.5 py-0.5 rounded-full text-xs font-bold"></span>
                                    </div>
                                    <p id="bondTypeLabel" class="text-xs sm:text-sm text-gray-600 font-medium mt-0.5"></p>
                                </div>
                            </div>

                            <!-- Prev / Next in Stack -->
                            <div class="flex items-center gap-1.5 w-full sm:w-auto justify-end">
                                <button type="button" id="prevBondBtn" class="flex-1 sm:flex-none px-3 py-2 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed text-xs font-bold text-gray-700 transition">
                                    → السابق
                                </button>
                                <button type="button" id="nextBondBtn" class="flex-1 sm:flex-none px-3 py-2 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed text-xs font-bold text-gray-700 transition">
                                    التالي ←
                                </button>
                            </div>
                        </div>

                        <!-- Bond Metadata Grid -->
                        <div class="p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                            <div class="bg-gray-50 rounded-xl p-3 border border-gray-100">
                                <div class="text-xs text-gray-500 mb-0.5">التاريخ (Date)</div>
                                <div id="bondDate" class="font-bold text-gray-900 font-mono"></div>
                            </div>
                            <div class="bg-gray-50 rounded-xl p-3 border border-gray-100">
                                <div class="text-xs text-gray-500 mb-0.5">العملية (Operation)</div>
                                <div id="bondOperation" class="font-bold text-gray-900"></div>
                            </div>
                            <div class="bg-gray-50 rounded-xl p-3 border border-gray-100">
                                <div id="bondReceiverTitle" class="text-xs text-gray-500 mb-0.5"></div>
                                <div id="bondReceiver" class="font-bold text-gray-900"></div>
                            </div>
                            <div class="bg-gray-50 rounded-xl p-3 border border-gray-100">
                                <div class="text-xs text-gray-500 mb-0.5">رقم السيارة (Vehicle)</div>
                                <div id="bondCar" class="font-bold text-gray-900"></div>
                            </div>
                            <div id="bondNoteBox" class="hidden sm:col-span-2 bg-amber-50/70 rounded-xl p-3 border border-amber-100">
                                <div class="text-xs text-amber-700 font-bold mb-0.5">ملاحظات (Note)</div>
                                <div id="bondNote" class="text-gray-800 whitespace-pre-line"></div>
                            </div>
                        </div>

                        <!-- Bond Items -->
                        <div class="px-4 sm:px-5 pb-4 sm:pb-5">
                            <h3 class="text-xs sm:text-sm font-bold text-gray-700 mb-2 flex items-center justify-between">
                                <span>📦 المواد المسجلة (Items)</span>
                                <span id="itemsCountBadge" class="text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full"></span>
                            </h3>
                            <div id="itemsContainer" class="border border-gray-200 rounded-xl overflow-hidden"></div>
                        </div>

                        <!-- Bond Image -->
                        <div id="imageSection" class="hidden px-4 sm:px-5 pb-5">
                            <div class="bg-gray-50 border border-gray-200 rounded-xl p-3 sm:p-4">
                                <div class="flex items-center justify-between mb-2.5">
                                    <span class="text-xs sm:text-sm font-bold text-gray-800">🖼️ صورة السند المرفقة</span>
                                    <a id="imageFullLink" href="#" target="_blank" class="text-xs text-blue-600 hover:underline font-bold">فتح في تبويب جديد ↗</a>
                                </div>
                                <button type="button" id="imagePreviewBtn" class="w-full block bg-white p-2 rounded-lg border border-gray-200 hover:border-blue-400 transition">
                                    <img id="bondImage" src="" alt="Bond Image" class="max-h-80 w-auto mx-auto rounded object-contain">
                                    <span class="block text-[11px] text-gray-400 mt-1.5">اضغط على الصورة للتكبير</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right/Bottom Column (lg: 5 cols): Related Bonds in Same Stack -->
                <div class="lg:col-span-5 bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="p-4 border-b border-gray-100 bg-gray-50/70">
                        <div class="flex items-center justify-between gap-2 mb-3">
                            <h2 id="relatedTitle" class="text-sm sm:text-base font-bold text-gray-900">📚 السندات المرتبطة</h2>
                            <span id="relatedCountBadge" class="text-xs font-bold bg-blue-100 text-blue-800 px-2.5 py-0.5 rounded-full">0</span>
                        </div>

                        <!-- Filter Input & Status Pills -->
                        <input
                            type="text"
                            id="relatedFilterInput"
                            placeholder="تصفية برقم السند أو المستلم..."
                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs sm:text-sm focus:border-blue-500 outline-none mb-2.5"
                        >
                        <div class="flex flex-wrap gap-1.5" id="statusFilterPills">
                            <button type="button" data-status="all" class="filter-pill active bg-gray-900 text-white px-2.5 py-1 rounded-lg text-xs font-bold transition">الكل</button>
                            <button type="button" data-status="normal" class="filter-pill bg-gray-100 text-gray-700 px-2.5 py-1 rounded-lg text-xs font-bold transition">سليم</button>
                            <button type="button" data-status="cancelled" class="filter-pill bg-gray-100 text-gray-700 px-2.5 py-1 rounded-lg text-xs font-bold transition">ملغي</button>
                            <button type="button" data-status="missing" class="filter-pill bg-gray-100 text-gray-700 px-2.5 py-1 rounded-lg text-xs font-bold transition">مفقود</button>
                        </div>
                    </div>

                    <!-- Related Bonds List -->
                    <div id="relatedBondsList" class="divide-y divide-gray-100 max-h-[65vh] lg:max-h-[75vh] overflow-y-auto"></div>
                </div>
            </div>
        </div>
    </main>

    <!-- Fullscreen Image Lightbox Modal -->
    <div id="imageModal" class="hidden fixed inset-0 z-50 bg-black/90 flex items-center justify-center p-3 sm:p-6">
        <button type="button" id="closeModalBtn" class="absolute top-4 left-4 bg-white/20 hover:bg-white/30 text-white rounded-full w-10 h-10 flex items-center justify-center text-2xl font-bold">&times;</button>
        <img id="modalImage" src="" alt="Full Bond Image" class="max-h-[90vh] max-w-full rounded-lg shadow-2xl object-contain">
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const lookupUrl = @json(route('bonds.inspectLookup'));
        const initialSerial = @json($initialSerial);
        const initialBondId = @json($initialBondId);

        const form = document.getElementById('inspectForm');
        const serialInput = document.getElementById('serialInput');
        const clearBtn = document.getElementById('clearBtn');
        const loadingState = document.getElementById('loadingState');
        const emptyState = document.getElementById('emptyState');
        const notFoundState = document.getElementById('notFoundState');
        const notFoundMsg = document.getElementById('notFoundMsg');
        const resultContainer = document.getElementById('resultContainer');
        const matchesSwitcher = document.getElementById('matchesSwitcher');
        const matchesList = document.getElementById('matchesList');

        const relatedFilterInput = document.getElementById('relatedFilterInput');
        const relatedBondsList = document.getElementById('relatedBondsList');
        const prevBondBtn = document.getElementById('prevBondBtn');
        const nextBondBtn = document.getElementById('nextBondBtn');

        const imageModal = document.getElementById('imageModal');
        const modalImage = document.getElementById('modalImage');
        const closeModalBtn = document.getElementById('closeModalBtn');

        let currentData = null;
        let activeStatusFilter = 'all';

        function toggleClearBtn() {
            clearBtn.classList.toggle('hidden', serialInput.value.trim() === '');
        }

        serialInput.addEventListener('input', toggleClearBtn);
        clearBtn.addEventListener('click', () => {
            serialInput.value = '';
            toggleClearBtn();
            serialInput.focus();
        });

        function statusBadgeClasses(status) {
            if (status === 'missing') return 'bg-red-100 text-red-800 border border-red-200';
            if (status === 'cancelled') return 'bg-amber-100 text-amber-800 border border-amber-200';
            return 'bg-emerald-100 text-emerald-800 border border-emerald-200';
        }

        async function fetchBond(params, scrollToTop = false) {
            const qs = new URLSearchParams(params).toString();
            loadingState.classList.remove('hidden');
            emptyState.classList.add('hidden');
            notFoundState.classList.add('hidden');
            resultContainer.classList.add('hidden');

            try {
                const res = await fetch(`${lookupUrl}?${qs}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                loadingState.classList.add('hidden');

                if (!res.ok || !data.found) {
                    notFoundMsg.textContent = data.message || 'لم يتم العثور على السند.';
                    notFoundState.classList.remove('hidden');
                    matchesSwitcher.classList.add('hidden');
                    return;
                }

                currentData = data;
                renderResult(data);

                const url = new URL(window.location.href);
                url.searchParams.set('serial', data.bond.bond_serial);
                url.searchParams.set('bond_id', data.bond.id);
                window.history.replaceState({}, '', url.toString());

                if (scrollToTop) {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            } catch (err) {
                loadingState.classList.add('hidden');
                notFoundMsg.textContent = 'حدث خطأ أثناء الاتصال بالخادم.';
                notFoundState.classList.remove('hidden');
            }
        }

        function renderResult(data) {
            const bond = data.bond;
            const stack = data.stack;
            const expectedStack = data.expected_stack;

            serialInput.value = bond.bond_serial;
            toggleClearBtn();

            if (data.matches && data.matches.length > 1) {
                matchesSwitcher.classList.remove('hidden');
                matchesList.innerHTML = data.matches.map(m => {
                    const isCurrent = m.id === bond.id;
                    return `<button type="button" data-bond-id="${m.id}" class="match-btn px-3 py-1.5 rounded-xl text-xs font-bold border transition ${
                        isCurrent
                            ? 'bg-blue-600 text-white border-blue-600'
                            : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'
                    }">${m.type === 'disbursement' ? '📤' : '📥'} ${m.type_label} (#${m.bond_serial} - ${m.status_label})</button>`;
                }).join('');
                matchesList.querySelectorAll('.match-btn').forEach(btn => {
                    btn.addEventListener('click', () => fetchBond({ bond_id: btn.dataset.bondId }));
                });
            } else {
                matchesSwitcher.classList.add('hidden');
            }

            // Stack Banner (Read-Only, no links to core pages)
            const stackBanner = document.getElementById('stackBanner');
            if (stack) {
                const mismatchWarning = (expectedStack && expectedStack.id !== stack.id)
                    ? `<div class="mt-2 pt-2 border-t border-blue-200/70 text-xs text-amber-800 font-semibold">⚠️ تنبيه: الرقم التسلسلي يقع ضمن نطاق دفتر آخر (#${expectedStack.id} - ${escapeHtml(expectedStack.stack_name)}: ${expectedStack.start_serial}..${expectedStack.end_serial}).</div>`
                    : '';

                stackBanner.className = 'rounded-2xl border border-blue-200 bg-blue-50 p-4 shadow-sm';
                stackBanner.innerHTML = `
                    <div>
                        <div class="text-xs font-bold text-blue-600">📚 الدفتر الحالي (Stack #${stack.id})</div>
                        <div class="text-base sm:text-lg font-extrabold text-gray-900 mt-0.5">${escapeHtml(stack.stack_name)}</div>
                        <div class="text-xs text-gray-600 font-mono mt-0.5">النطاق: ${stack.start_serial} .. ${stack.end_serial} &bull; الإجمالي: ${stack.stats.total} سند (سليم: ${stack.stats.normal} | ملغي: ${stack.stats.cancelled} | مفقود: ${stack.stats.missing})</div>
                    </div>
                    ${mismatchWarning}
                `;
            } else {
                const expectedHint = expectedStack
                    ? `<div class="mt-1.5 text-xs text-amber-900">💡 النطاق يطابق الدفتر: <span class="font-bold">#${expectedStack.id} - ${escapeHtml(expectedStack.stack_name)} (${expectedStack.start_serial}..${expectedStack.end_serial})</span></div>`
                    : '';
                stackBanner.className = 'rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-sm';
                stackBanner.innerHTML = `
                    <div class="text-sm font-bold text-amber-900">📂 هذا السند غير مخصص لأي دفتر بعد</div>
                    ${expectedHint}
                `;
            }

            // Bond Card Details
            document.getElementById('bondTypeIcon').textContent = bond.type === 'disbursement' ? '📤' : '📥';
            document.getElementById('bondSerial').textContent = bond.bond_serial;
            const badge = document.getElementById('bondStatusBadge');
            badge.textContent = bond.status_label;
            badge.className = `px-2.5 py-0.5 rounded-full text-xs font-bold ${statusBadgeClasses(bond.status)}`;
            document.getElementById('bondTypeLabel').textContent = bond.type_label;

            document.getElementById('bondDate').textContent = bond.date || '-';
            document.getElementById('bondOperation').textContent = bond.operation_name || '-';
            document.getElementById('bondReceiverTitle').textContent = bond.type === 'disbursement' ? 'صُرف إلى (Disbursed To)' : 'وارد من (Received From)';
            document.getElementById('bondReceiver').textContent = bond.received_from || '-';
            document.getElementById('bondCar').textContent = bond.car_number || 'N/A';

            const noteBox = document.getElementById('bondNoteBox');
            if (bond.note) {
                noteBox.classList.remove('hidden');
                document.getElementById('bondNote').textContent = bond.note;
            } else {
                noteBox.classList.add('hidden');
            }

            // Items
            const itemsContainer = document.getElementById('itemsContainer');
            document.getElementById('itemsCountBadge').textContent = `${bond.items.length} صنف`;
            if (bond.items.length > 0) {
                itemsContainer.innerHTML = `
                    <table class="w-full text-xs sm:text-sm">
                        <thead class="bg-gray-50 text-gray-600 border-b border-gray-200">
                            <tr>
                                <th class="p-2.5 text-right font-bold">البيان / المادة</th>
                                <th class="p-2.5 text-center font-bold w-24">الكمية</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            ${bond.items.map(item => `
                                <tr>
                                    <td class="p-2.5 text-gray-900 font-medium">${escapeHtml(item.item_description)}</td>
                                    <td class="p-2.5 text-center font-mono font-bold text-gray-800">${item.quantity}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                `;
            } else {
                itemsContainer.innerHTML = `<div class="p-4 text-center text-xs text-gray-400">لا توجد بنود مسجلة لهذا السند.</div>`;
            }

            // Image
            const imageSection = document.getElementById('imageSection');
            if (bond.has_image && bond.image_url) {
                imageSection.classList.remove('hidden');
                document.getElementById('bondImage').src = bond.image_url;
                document.getElementById('imageFullLink').href = bond.image_url;
                modalImage.src = bond.image_url;
            } else {
                imageSection.classList.add('hidden');
            }

            // Prev / Next buttons
            const related = data.related_bonds || [];
            const currentIdx = related.findIndex(b => b.id === bond.id);
            prevBondBtn.disabled = currentIdx <= 0;
            nextBondBtn.disabled = currentIdx === -1 || currentIdx >= related.length - 1;
            prevBondBtn.onclick = () => {
                if (currentIdx > 0) fetchBond({ bond_id: related[currentIdx - 1].id });
            };
            nextBondBtn.onclick = () => {
                if (currentIdx !== -1 && currentIdx < related.length - 1) {
                    fetchBond({ bond_id: related[currentIdx + 1].id });
                }
            };

            document.getElementById('relatedTitle').textContent = stack
                ? `📚 سندات الدفتر (${stack.stack_name})`
                : '📂 سندات قريبة غير مخصصة';
            renderRelatedBonds();

            resultContainer.classList.remove('hidden');
        }

        function renderRelatedBonds() {
            if (!currentData) return;
            const term = relatedFilterInput.value.trim().toLowerCase();
            const related = (currentData.related_bonds || []).filter(b => {
                if (activeStatusFilter !== 'all' && b.status !== activeStatusFilter) return false;
                if (term !== '') {
                    const hay = `${b.bond_serial} ${b.received_from || ''} ${b.operation_name || ''}`.toLowerCase();
                    if (!hay.includes(term)) return false;
                }
                return true;
            });

            document.getElementById('relatedCountBadge').textContent = related.length;

            if (related.length === 0) {
                relatedBondsList.innerHTML = `<div class="p-6 text-center text-xs text-gray-400">لا توجد سندات مطابقة للتصفية.</div>`;
                return;
            }

            relatedBondsList.innerHTML = related.map(b => `
                <button
                    type="button"
                    data-bond-id="${b.id}"
                    class="related-bond-item w-full text-right p-3.5 hover:bg-blue-50/70 transition flex items-center justify-between gap-3 ${b.is_current ? 'bg-blue-50 border-r-4 border-blue-600' : ''}"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="font-mono font-bold text-sm ${b.is_current ? 'text-blue-700' : 'text-gray-900'}">#${escapeHtml(b.bond_serial)}</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold ${statusBadgeClasses(b.status)}">${b.status_label}</span>
                            ${b.has_image ? '<span class="text-xs" title="توجد صورة">🖼️</span>' : ''}
                        </div>
                        <div class="text-xs text-gray-600 truncate mt-0.5">${escapeHtml(b.received_from || '-')} &bull; <span class="font-mono">${b.date || ''}</span></div>
                    </div>
                    <span class="text-xs font-bold ${b.is_current ? 'text-blue-600' : 'text-gray-400'} shrink-0">
                        ${b.is_current ? 'معروض الآن' : 'فحص ←'}
                    </span>
                </button>
            `).join('');

            relatedBondsList.querySelectorAll('.related-bond-item').forEach(btn => {
                btn.addEventListener('click', () => {
                    const isMobile = window.innerWidth < 1024;
                    fetchBond({ bond_id: btn.dataset.bondId }, isMobile);
                });
            });
        }

        relatedFilterInput.addEventListener('input', renderRelatedBonds);

        document.querySelectorAll('#statusFilterPills .filter-pill').forEach(pill => {
            pill.addEventListener('click', () => {
                activeStatusFilter = pill.dataset.status;
                document.querySelectorAll('#statusFilterPills .filter-pill').forEach(p => {
                    p.classList.remove('bg-gray-900', 'text-white');
                    p.classList.add('bg-gray-100', 'text-gray-700');
                });
                pill.classList.remove('bg-gray-100', 'text-gray-700');
                pill.classList.add('bg-gray-900', 'text-white');
                renderRelatedBonds();
            });
        });

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const serial = serialInput.value.trim();
            if (!serial) {
                serialInput.focus();
                return;
            }
            fetchBond({ serial });
        });

        document.getElementById('imagePreviewBtn').addEventListener('click', () => {
            if (modalImage.src) imageModal.classList.remove('hidden');
        });
        closeModalBtn.addEventListener('click', () => imageModal.classList.add('hidden'));
        imageModal.addEventListener('click', (e) => {
            if (e.target === imageModal) imageModal.classList.add('hidden');
        });

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        toggleClearBtn();
        if (initialBondId) {
            fetchBond({ bond_id: initialBondId });
        } else if (initialSerial) {
            fetchBond({ serial: initialSerial });
        }
    });
    </script>
</body>
</html>
