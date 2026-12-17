/*
 * صفحة إضافة فاتورة بيع منتجات — إدارة أسطر الأصناف بنظام الكروت الحديث والحساب الفوري للإجمالي.
 */
(function () {
    document.addEventListener('wheel', function (e) {
        if (e.target && e.target.type === 'number') {
            e.target.blur();
            e.preventDefault();
        }
    }, { passive: false });

    document.addEventListener('focusin', function (e) {
        if (e.target && (e.target.type === 'number' || e.target.classList.contains('product-code-input'))) {
            e.target.select();
        }
    });

    let itemCount = window.SOLD_PRODUCTS_ITEM_COUNT || 1;
    const itemsDiv = document.getElementById('items');

    function updateRowNumbers() {
        if (!itemsDiv) return;
        const rows = itemsDiv.querySelectorAll('.item-row');
        rows.forEach((row, idx) => {
            const numSpan = row.querySelector('.row-number');
            if (numSpan) numSpan.textContent = idx + 1;
        });
    }

    function formatNumber(num) {
        if (isNaN(num)) return '0.00';
        return Number(num).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function updateTotals() {
        let grandTotal = 0;
        let hasAnyLine = false;

        document.querySelectorAll('.item-row').forEach((row) => {
            const sackDozensInput = row.querySelector('.sack-dozens');
            const sacksInput = row.querySelector('.sacks');
            const piecesInput = row.querySelector('.pieces');
            const unitPriceInput = row.querySelector('.unit-price');

            const sackDozens = parseFloat(sackDozensInput?.value) || 0;
            const sacks = parseFloat(sacksInput?.value) || 0;
            const pieces = parseFloat(piecesInput?.value) || 0;
            const unitPrice = parseFloat(unitPriceInput?.value) || 0;

            if (sackDozensInput) {
                const requiresDozens = sacks > 0;
                sackDozensInput.required = requiresDozens;
                sackDozensInput.min = requiresDozens ? '1' : '0';
            }

            const hasRowInput =
                (sackDozensInput?.value ?? '') !== '' ||
                (sacksInput?.value ?? '') !== '' ||
                (piecesInput?.value ?? '') !== '' ||
                (unitPriceInput?.value ?? '') !== '' ||
                (row.querySelector('.product-name-input')?.value ?? '') !== '';

            const totalPieces = (sacks * sackDozens * 12) + pieces;
            const totalPiecesField = row.querySelector('.total-pieces');
            if (totalPiecesField) {
                totalPiecesField.value = hasRowInput && totalPieces > 0 ? totalPieces.toFixed(0) : (hasRowInput ? '0' : '');
            }

            const lineTotal = totalPieces * unitPrice;
            const lineTotalField = row.querySelector('.line-total');
            if (lineTotalField) {
                lineTotalField.value = hasRowInput && lineTotal > 0 ? lineTotal.toFixed(2) : (hasRowInput ? '0.00' : '');
            }

            if (hasRowInput && lineTotal > 0) {
                hasAnyLine = true;
                grandTotal += lineTotal;
            }
        });

        const discountInput = document.querySelector('input[name="discount"]');
        const additionalInput = document.querySelector('input[name="additional_amount"]');
        const discount = parseFloat(discountInput?.value) || 0;
        const additionalAmount = parseFloat(additionalInput?.value) || 0;
        const hasMoneyInput = (discountInput?.value ?? '') !== '' || (additionalInput?.value ?? '') !== '';

        const finalTotal = grandTotal - discount + additionalAmount;
        const grandTotalField = document.getElementById('grand_total');
        const grandTotalDisplay = document.getElementById('grand_total_display');

        if (grandTotalField) {
            grandTotalField.value = (hasAnyLine || hasMoneyInput) ? finalTotal.toFixed(2) : '0.00';
        }
        if (grandTotalDisplay) {
            grandTotalDisplay.textContent = (hasAnyLine || hasMoneyInput) ? formatNumber(finalTotal) : '0.00';
        }
    }

    function createItemRow(idx) {
        const newRow = document.createElement('div');
        newRow.className = 'item-row';
        newRow.dataset.rowIndex = String(idx);
        newRow.innerHTML = `
            <div class="item-row-header">
                <div class="item-badge-wrap">
                    <span class="item-index-badge"><i class="fas fa-tag"></i> صنف <span class="row-number">${idx + 1}</span></span>
                </div>
                <button type="button" class="remove-item" title="حذف هذا الصنف">
                    <i class="fas fa-trash-alt"></i> حذف الصنف
                </button>
            </div>

            <div class="item-row-main" style="display: grid; grid-template-columns: minmax(200px, 2fr) minmax(140px, 1fr); gap: 14px;">
                <div class="item-field item-field-name">
                    <label><i class="fas fa-box-open text-primary"></i> اسم المنتج أو الموديل <span class="text-danger">*</span></label>
                    <div class="product-input-wrapper">
                        <input type="text" name="product_name[${idx}]" class="product-name-input" placeholder="اسم المنتج أو الموديل أو الصنف" required autocomplete="off">
                    </div>
                </div>
                <div class="item-field item-field-code">
                    <label><i class="fas fa-barcode text-primary"></i> كود المنتج <span class="text-muted" style="font-weight: normal; font-size: 0.8rem;">(أرقام / حروف / رموز)</span></label>
                    <div class="product-code-wrapper">
                        <input type="text" name="product_code[${idx}]" class="product-code-input" placeholder="مثال: PRD-101 أو #A20" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="item-row-grid">
                <div class="item-field">
                    <label><i class="fas fa-layer-group"></i> دست في الشكارة</label>
                    <input type="number" name="sack_dozens[${idx}]" class="sack-dozens" min="0" placeholder="0">
                </div>

                <div class="item-field">
                    <label><i class="fas fa-shopping-bag"></i> عدد الشكاير</label>
                    <input type="number" name="sacks[${idx}]" class="sacks" min="0" placeholder="0">
                </div>

                <div class="item-field">
                    <label><i class="fas fa-cubes"></i> قطع إضافية</label>
                    <input type="number" name="pieces[${idx}]" class="pieces" min="0" placeholder="0">
                </div>

                <div class="item-field item-calc-box">
                    <label><i class="fas fa-calculator"></i> إجمالي القطع</label>
                    <div class="calc-display-wrap">
                        <input type="number" class="total-pieces" readonly tabindex="-1" aria-readonly="true" placeholder="0">
                        <span class="field-unit">قطعة</span>
                    </div>
                </div>

                <div class="item-field item-calc-box">
                    <label><i class="fas fa-coins text-warning"></i> سعر الوحدة <span class="text-danger">*</span></label>
                    <div class="calc-display-wrap">
                        <input type="number" name="unit_price[${idx}]" class="unit-price" step="0.01" min="0.01" placeholder="0.00" required>
                        <span class="field-unit">ج.م</span>
                    </div>
                </div>

                <div class="item-field item-calc-box item-total-box">
                    <label><i class="fas fa-receipt text-success"></i> إجمالي الصنف</label>
                    <div class="calc-display-wrap total-highlight">
                        <input type="number" class="line-total" readonly tabindex="-1" aria-readonly="true" placeholder="0.00">
                        <span class="field-unit">ج.م</span>
                    </div>
                </div>
            </div>
        `;
        return newRow;
    }

    function handleAddItem() {
        if (!itemsDiv) return;
        const newRow = createItemRow(itemCount);
        itemsDiv.appendChild(newRow);
        itemCount++;
        updateTotals();
        updateRowNumbers();
        const newNameInput = newRow.querySelector('.product-name-input');
        if (newNameInput) newNameInput.focus();
    }

    const addBtn = document.getElementById('add-item');
    if (addBtn) addBtn.addEventListener('click', handleAddItem);

    const addBtnBottom = document.getElementById('add-item-bottom');
    if (addBtnBottom) addBtnBottom.addEventListener('click', handleAddItem);

    if (itemsDiv) {
        itemsDiv.addEventListener('click', function (e) {
            const removeBtn = e.target.classList.contains('remove-item') ? e.target : e.target.closest('.remove-item');
            if (removeBtn) {
                const rows = itemsDiv.querySelectorAll('.item-row');
                if (rows.length > 1) {
                    const rowToRemove = removeBtn.closest('.item-row');
                    if (rowToRemove) {
                        rowToRemove.remove();
                        updateTotals();
                        updateRowNumbers();
                    }
                } else {
                    const onlyRow = removeBtn.closest('.item-row');
                    if (onlyRow) {
                        onlyRow.classList.remove('row-warning-pulse');
                        void onlyRow.offsetWidth;
                        onlyRow.classList.add('row-warning-pulse');
                        setTimeout(() => onlyRow.classList.remove('row-warning-pulse'), 700);
                    }
                    const warningMsg = 'يجب الإبقاء على صنف واحد على الأقل في الفاتورة.';
                    if (typeof window.showAlertDialog === 'function') {
                        window.showAlertDialog({
                            title: 'تنبيه',
                            message: warningMsg,
                            type: 'warning',
                            confirmText: 'حسناً',
                            confirmIcon: 'fa-check'
                        });
                    } else if (typeof window.showToast === 'function') {
                        window.showToast(warningMsg, 'warning');
                    } else {
                        alert(warningMsg);
                    }
                }
            }
        });

        itemsDiv.addEventListener('input', function () {
            updateTotals();
        });
        itemsDiv.addEventListener('change', function () {
            updateTotals();
        });
    }

    const discInp = document.querySelector('input[name="discount"]');
    if (discInp) {
        discInp.addEventListener('input', updateTotals);
        discInp.addEventListener('change', updateTotals);
    }

    const addInp = document.querySelector('input[name="additional_amount"]');
    if (addInp) {
        addInp.addEventListener('input', updateTotals);
        addInp.addEventListener('change', updateTotals);
    }

    // Property descriptor setter trap to keep grand_total and grand_total_display in perfect sync
    const grandTotalField = document.getElementById('grand_total');
    const grandTotalDisplay = document.getElementById('grand_total_display');
    if (grandTotalField && grandTotalDisplay) {
        try {
            const desc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
            if (desc) {
                Object.defineProperty(grandTotalField, 'value', {
                    get() { return desc.get.call(this); },
                    set(v) {
                        desc.set.call(this, v);
                        const n = parseFloat(v);
                        grandTotalDisplay.textContent = !isNaN(n) ? formatNumber(n) : (v || '0.00');
                    }
                });
            }
        } catch (e) {}
    }

    updateRowNumbers();
    updateTotals();
})();
