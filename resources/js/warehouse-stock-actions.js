import 'lineicons/dist/lineicons.css';

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;',
}));

export const warehouseGearIcon = '<i class="lni lni-gear-1" style="font-size:18px !important" aria-hidden="true"></i>';

export async function chooseWarehouseStockAction(itemLabel) {
    if (!window.Swal?.fire) {
        throw new Error('SweetAlert2 tidak tersedia untuk mengelola stok.');
    }

    const result = await window.Swal.fire({
        title: 'Kelola Stok',
        text: itemLabel,
        showCancelButton: true,
        showDenyButton: true,
        confirmButtonText: 'Koreksi stok',
        denyButtonText: 'Ubah lokasi',
        cancelButtonText: 'Tutup',
    });

    if (result.isConfirmed) return 'correct';
    if (result.isDenied) return 'location';
    return null;
}

export async function promptWarehouseStockCorrection(itemLabel, currentQuantity, maxQuantity) {
    const result = await window.Swal.fire({
        title: 'Koreksi Stok',
        html: `<p class="mb-3 text-left text-sm text-gray-600 dark:text-gray-300">${escapeHtml(itemLabel)}</p>
            <label for="warehouse-counted-quantity" class="block text-left text-sm font-medium">Jumlah fisik saat ini (meter, maksimal ${escapeHtml(maxQuantity)} m)
                <input id="warehouse-counted-quantity" type="number" min="0" max="${escapeHtml(maxQuantity)}" step="0.01" value="${escapeHtml(currentQuantity)}" class="swal2-input">
            </label>
            <label for="warehouse-count-reason" class="mt-3 block text-left text-sm font-medium">Alasan koreksi
                <textarea id="warehouse-count-reason" maxlength="2000" class="swal2-textarea" placeholder="Contoh: hasil hitung fisik"></textarea>
            </label>`,
        showCancelButton: true,
        confirmButtonText: 'Simpan koreksi',
        cancelButtonText: 'Batal',
        preConfirm: () => {
            const quantityValue = document.getElementById('warehouse-counted-quantity').value.trim();
            const reason = document.getElementById('warehouse-count-reason').value.trim();
            if (!/^\d+(?:\.\d{1,2})?$/.test(quantityValue) || Number(quantityValue) > Number(maxQuantity)) {
                window.Swal.showValidationMessage('Jumlah harus antara nol dan qty awal roll, maksimal dua angka desimal.');
                return false;
            }
            if (!reason) {
                window.Swal.showValidationMessage('Alasan koreksi wajib diisi.');
                return false;
            }

            return { qty_counted: Number(quantityValue), reason };
        },
    });

    return result.isConfirmed ? result.value : null;
}
