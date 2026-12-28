const MONTH_NAMES = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember"
];

function getLocalDateFormat(date) {
    if (!date) return '';
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getPriceColor(isSelected, finalStatus) {
    if (isSelected) {
        return 'text-blue-100';
    }
    if (finalStatus === 'kosong') {
        return 'text-gray-500';
    }
    return 'text-gray-400';
}

function determineSlotStatus(slot, isToday, now) {
    if (!isToday || slot.status !== 'kosong') {
        return slot.status;
    }
    const [slotHour, slotMinute] = slot.jam.split(':').map(Number);
    if (slotHour < now.getHours() || (slotHour === now.getHours() && slotMinute <= now.getMinutes())) {
        return 'lewat';
    }
    return 'kosong';
}

function getStatusLabel(finalStatus) {
    if (finalStatus === 'terisi' || finalStatus === 'tutup') {
        return `<span class="text-red-500 font-bold block">&middot; ${finalStatus.toUpperCase()}</span>`;
    }
    if (finalStatus === 'lewat') {
        return '<span class="text-gray-400 font-bold block">&middot; LEWAT</span>';
    }
    return '';
}

function renderPrevMonthEmptyDays(container, firstDay, daysInPrevMonth) {
    for (let i = firstDay - 1; i >= 0; i--) {
        const emptyDiv = document.createElement('div');
        emptyDiv.className = 'calendar-day empty text-transparent';
        emptyDiv.textContent = daysInPrevMonth - i;
        container.appendChild(emptyDiv);
    }
}

function createDayCell(ctx, fullDate, day, today) {
    const dateStr = getLocalDateFormat(fullDate);
    const dayDiv = document.createElement('div');
    dayDiv.classList.add('calendar-day');
    dayDiv.textContent = day;

    if (fullDate < today) {
        dayDiv.classList.add('past');
        return dayDiv;
    }

    if (fullDate.getTime() === today.getTime()) dayDiv.classList.add('today');
    if (ctx.selectedDate && fullDate.getTime() === new Date(ctx.selectedDate).setHours(0, 0, 0, 0)) {
        dayDiv.classList.add('selected');
    }

    const hasSlot = ctx.selectedSlots.some(s => s.date === dateStr);
    const isNotCurrentlySelected = !ctx.selectedDate || fullDate.getTime() !== new Date(ctx.selectedDate).setHours(0, 0, 0, 0);

    if (hasSlot && isNotCurrentlySelected) {
        dayDiv.className = 'calendar-day bg-primary-light text-primary ring-1 ring-primary font-bold';
    }

    dayDiv.onclick = () => selectDate(ctx, fullDate);
    return dayDiv;
}

function renderCurrentMonthDays(ctx, container, year, month, daysInMonth) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    for (let day = 1; day <= daysInMonth; day++) {
        const fullDate = new Date(year, month, day);
        fullDate.setHours(0, 0, 0, 0);

        const dayCell = createDayCell(ctx, fullDate, day, today);
        container.appendChild(dayCell);
    }
}

function renderNextMonthEmptyDays(container) {
    const remaining = 42 - container.children.length;
    for (let i = 1; i <= remaining; i++) {
        const emptyDiv = document.createElement('div');
        emptyDiv.className = 'calendar-day empty text-transparent';
        emptyDiv.textContent = i;
        container.appendChild(emptyDiv);
    }
}

function renderCalendar(ctx) {
    const year = ctx.currentDate.getFullYear();
    const month = ctx.currentDate.getMonth();

    const monthEl = document.getElementById('calendarMonth');
    if (monthEl) monthEl.textContent = `${MONTH_NAMES[month]} ${year}`;

    const calendarDays = document.getElementById('calendarDays');
    if (!calendarDays) return;
    calendarDays.innerHTML = '';

    const firstDay = new Date(year, month, 1).getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const daysInPrevMonth = new Date(year, month, 0).getDate();

    renderPrevMonthEmptyDays(calendarDays, firstDay, daysInPrevMonth);
    renderCurrentMonthDays(ctx, calendarDays, year, month, daysInMonth);
    renderNextMonthEmptyDays(calendarDays);
}

function isSlotExpired(dateStr, jam, now) {
    const todayStr = getLocalDateFormat(now);
    if (dateStr < todayStr) {
        return true;
    }
    if (dateStr > todayStr) {
        return false;
    }
    const [slotHour, slotMinute] = jam.split(':').map(Number);
    return slotHour < now.getHours() || (slotHour === now.getHours() && slotMinute <= now.getMinutes());
}

function showExpiredSlotNotice(removedCount) {
    const formEl = document.getElementById('bookingForm');
    if (!formEl) return;
    let notice = document.getElementById('expiredSlotNotice');
    if (!notice) {
        notice = document.createElement('div');
        notice.id = 'expiredSlotNotice';
        notice.className = 'mb-4 rounded-tenant-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800';
        formEl.parentNode.insertBefore(notice, formEl);
    }
    notice.textContent = `${removedCount} slot yang sudah melewati batas waktu telah dikeluarkan dari pilihan Anda. Total harga dan data pemesanan telah diperbarui.`;
}

function pruneExpiredSelectedSlots(ctx, loadedDateStr = null, loadedSlots = null) {
    const now = new Date();
    const beforeCount = ctx.selectedSlots.length;
    ctx.selectedSlots = ctx.selectedSlots.filter((s) => {
        if (isSlotExpired(s.date, s.jam, now)) {
            return false;
        }
        if (loadedDateStr && loadedSlots && s.date === loadedDateStr) {
            const matched = loadedSlots.find(slot => slot.jam === s.jam);
            if (matched && matched.status !== 'kosong') {
                return false;
            }
        }
        return true;
    });
    const removedCount = beforeCount - ctx.selectedSlots.length;
    if (removedCount > 0) {
        renderCalendar(ctx);
        updateSelectedInfo(ctx);
        showExpiredSlotNotice(removedCount);
    }
    return removedCount;
}

function selectDate(ctx, date) {
    ctx.selectedDate = date;
    renderCalendar(ctx);

    const dateStr = getLocalDateFormat(date);

    const formBookingDate = document.getElementById('formBookingDate');
    if (formBookingDate) formBookingDate.value = dateStr;

    const slotGrid = document.getElementById('slotGrid');
    if (!slotGrid) return;

    if (ctx.activeFetchController) {
        ctx.activeFetchController.abort();
    }
    const controller = new AbortController();
    ctx.activeFetchController = controller;
    ctx.latestFetchId += 1;
    const fetchId = ctx.latestFetchId;

    slotGrid.innerHTML = '<div class="col-span-2 text-center py-8 text-gray-500 bg-gray-50 rounded-tenant-md animate-pulse border border-dashed border-gray-300 text-sm">Memuat slot...</div>';

    fetch(`${ctx.fetchUrl}?field_id=${ctx.fieldId}&date=${dateStr}`, { signal: controller.signal })
        .then(res => res.json())
        .then(data => {
            if (fetchId !== ctx.latestFetchId || getLocalDateFormat(ctx.selectedDate) !== dateStr) {
                return;
            }
            ctx.allSlots = data.slots || [];
            pruneExpiredSelectedSlots(ctx, dateStr, ctx.allSlots);
            renderSlotJam(ctx);
        })
        .catch((err) => {
            if (err?.name === 'AbortError' || fetchId !== ctx.latestFetchId || getLocalDateFormat(ctx.selectedDate) !== dateStr) {
                return;
            }
            slotGrid.innerHTML = '<div class="col-span-2 text-center py-8 text-red-500 text-sm">Gagal memuat jadwal slot.</div>';
        });
}

function handleSlotClick(ctx, slot, dateStr) {
    const existingIdx = ctx.selectedSlots.findIndex(s => s.date === dateStr && s.jam === slot.jam);
    if (existingIdx > -1) {
        ctx.selectedSlots.splice(existingIdx, 1);
    } else {
        ctx.selectedSlots.push({
            date: dateStr,
            jam: slot.jam,
            jam_akhir: slot.jam_akhir,
            harga: slot.harga
        });
    }
    renderSlotJam(ctx);
    renderCalendar(ctx);
    updateSelectedInfo(ctx);
}

function createSlotButton(ctx, slot, finalStatus, isSelected, dateStr) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'slot-pill flex flex-col justify-center items-center gap-1';

    if (finalStatus === 'kosong') {
        btn.classList.add(isSelected ? 'selected' : 'kosong');
        btn.onclick = () => handleSlotClick(ctx, slot, dateStr);
    } else {
        btn.classList.add(finalStatus);
        btn.disabled = true;
    }

    const statusLabel = getStatusLabel(finalStatus);
    const priceColor = getPriceColor(isSelected, finalStatus);

    btn.innerHTML = `
        <span class="block">${slot.jam.substring(0, 5)} - ${slot.jam_akhir.substring(0, 5)}</span>
        <span class="block text-xs font-medium ${priceColor}">
            Rp ${new Intl.NumberFormat('id-ID').format(slot.harga)}
            ${statusLabel}
        </span>
    `;
    return btn;
}

function renderSlotJam(ctx) {
    const slotGrid = document.getElementById('slotGrid');
    if (!slotGrid) return;
    slotGrid.innerHTML = '';

    if (ctx.allSlots.length === 0) {
        slotGrid.innerHTML = '<div class="col-span-2 text-center py-8 text-gray-500 text-sm bg-gray-50 rounded-tenant-md border border-dashed border-gray-300">Tidak ada slot jam tersedia untuk tanggal ini.</div>';
        return;
    }

    const dateStr = getLocalDateFormat(ctx.selectedDate);
    const now = new Date();
    const isToday = ctx.selectedDate.toDateString() === now.toDateString();

    ctx.allSlots.forEach((slot) => {
        const finalStatus = determineSlotStatus(slot, isToday, now);
        const isSelected = ctx.selectedSlots.some(s => s.date === dateStr && s.jam === slot.jam);
        const btn = createSlotButton(ctx, slot, finalStatus, isSelected, dateStr);
        slotGrid.appendChild(btn);
    });
}

function updateSelectedInfo(ctx) {
    const infoEl = document.getElementById('selectedInfo');
    const submitBtnTarget = document.getElementById('submitBtn');
    const formSelectedSlots = document.getElementById('formSelectedSlots');
    const hasSlots = ctx.selectedSlots.length > 0;

    let submitBtn = null;
    if (submitBtnTarget) {
        submitBtn = submitBtnTarget.tagName === 'BUTTON'
            ? submitBtnTarget
            : submitBtnTarget.querySelector('button');
    }

    if (infoEl) {
        if (hasSlots) {
            const uniqueDates = new Set(ctx.selectedSlots.map(s => s.date)).size;
            infoEl.textContent = `${ctx.selectedSlots.length} Slot di ${uniqueDates} Hari Berbeda`;
        } else {
            infoEl.textContent = 'Belum dipilih';
        }
    }

    if (submitBtn) {
        submitBtn.disabled = !hasSlots;
    }

    if (formSelectedSlots) {
        formSelectedSlots.value = JSON.stringify(hasSlots ? ctx.selectedSlots : []);
    }

    const total = ctx.selectedSlots.reduce((sum, s) => sum + s.harga, 0);
    const countEl = document.getElementById('selectedCount');
    const priceEl = document.getElementById('totalPrice');

    if (countEl) countEl.textContent = ctx.selectedSlots.length;
    if (priceEl) priceEl.textContent = 'Rp ' + new Intl.NumberFormat('id-ID').format(total);
}

function changeMonth(ctx, delta) {
    // Anchor to day 1 so navigating from 29/30/31 never overflows into the following month.
    ctx.currentDate = new Date(ctx.currentDate.getFullYear(), ctx.currentDate.getMonth() + delta, 1);
    renderCalendar(ctx);
}

export function initializeBookingApp() {
    const appData = document.getElementById('booking-app');
    if (!appData) return;

    const today = new Date();
    const ctx = {
        fieldId: appData.dataset.fieldId,
        fetchUrl: appData.dataset.fetchUrl,
        currentDate: new Date(today.getFullYear(), today.getMonth(), 1),
        selectedDate: null,
        allSlots: [],
        selectedSlots: [],
        activeFetchController: null,
        latestFetchId: 0
    };

    const bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        bookingForm.addEventListener('submit', (e) => {
            const removed = pruneExpiredSelectedSlots(ctx);
            if (removed > 0) {
                e.preventDefault();
                renderSlotJam(ctx);
            }
        });
    }

    const prevBtn = document.getElementById('btnPrevMonth');
    if (prevBtn) {
        prevBtn.onclick = () => changeMonth(ctx, -1);
    }

    const nextBtn = document.getElementById('btnNextMonth');
    if (nextBtn) {
        nextBtn.onclick = () => changeMonth(ctx, 1);
    }

    const initialToday = new Date();
    initialToday.setHours(0, 0, 0, 0);

    renderCalendar(ctx);
    selectDate(ctx, initialToday);
}
