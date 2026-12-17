/*
 * إضافة فاتورة عميل خاص — بحث متقدم بالاسم أو الكود، إدارة أسطر الأصناف، والحساب الفوري.
 * يعتمد على window.PRIVATE_PRICE_LIST وwindow.PRIVATE_ITEM_COUNT التي تُحقن من الصفحة.
 */
(function () {
    const priceList = window.PRIVATE_PRICE_LIST || [];

    // منع تغيير الأرقام بعجلة الماوس
    document.addEventListener('wheel', function (e) {
        if (e.target && e.target.type === 'number') {
            e.target.blur();
            e.preventDefault();
        }
    }, { passive: false });

    // تحديد النص فوراً عند التركيز على أي حقل رقمي لتسهيل الكتابة مباشرة بدون الحاجة لمسح 0
    document.addEventListener('focusin', function (e) {
        if (e.target && (e.target.type === 'number' || e.target.classList.contains('product-code-input'))) {
            e.target.select();
        }
    });

    // إغلاق أي قائمة منسدلة عند النقر خارجها
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.product-input-wrapper') && !e.target.closest('.product-code-wrapper')) {
            document.querySelectorAll('.price-dropdown').forEach(dd => {
                dd.style.display = 'none';
                dd.innerHTML = '';
            });
        }
    });

    let itemCount = window.PRIVATE_ITEM_COUNT || 1;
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

    // تنظيف وتوحيد الحروف العربية للبحث المرن
    function normalizeArabic(text) {
        if (!text) return '';
        return String(text)
            .trim()
            .toLowerCase()
            .replace(/[أإآ]/g, 'ا')
            .replace(/ة/g, 'ه')
            .replace(/ى/g, 'ي')
            .replace(/[\u064B-\u065F]/g, '');
    }

    // بحث بالاسم اعتماداً على أول كلمة والاسم الكامل
    function searchByName(query) {
        const normQ = normalizeArabic(query);
        if (!normQ) return [];
        const firstWordQ = normQ.split(/\s+/)[0];

        return priceList.filter(item => {
            const itemNorm = normalizeArabic(item.item_name);
            const itemFirstWord = itemNorm.split(/\s+/)[0];
            return itemNorm.startsWith(normQ) ||
                   itemFirstWord.startsWith(firstWordQ) ||
                   itemNorm.includes(firstWordQ);
        });
    }

    // بحث بكود المنتج (مطابقة دقيقة أو بالبداية)
    function searchByCode(query) {
        const cleanQ = String(query).trim().toLowerCase();
        if (!cleanQ) return [];
        return priceList.filter(item => {
            const code = (item.product_code || '').trim().toLowerCase();
            return code === cleanQ || code.startsWith(cleanQ);
        });
    }

    function applySelectedPrice(row, item) {
        const nameInput = row.querySelector('.product-name-input');
        const codeInput = row.querySelector('.product-code-input');
        const priceIdInput = row.querySelector('.price-id');
        const unitPriceField = row.querySelector('.unit-price');
        const pill = row.querySelector('.item-matched-pill');
        const dropdown = row.querySelector('.price-dropdown');

        if (dropdown) {
            dropdown.style.display = 'none';
            dropdown.innerHTML = '';
        }

        if (item) {
            if (nameInput) nameInput.value = item.item_name;
            if (codeInput) codeInput.value = item.product_code || '';
            if (priceIdInput) priceIdInput.value = item.id;
            if (unitPriceField) unitPriceField.value = parseFloat(item.price_per_unit).toFixed(2);
            if (pill) {
                pill.className = 'item-matched-pill text-success';
                const codeBadge = item.product_code ? ` [كود: ${item.product_code}]` : '';
                pill.innerHTML = `<i class="fas fa-check-circle"></i> معتمد: ${parseFloat(item.price_per_unit).toFixed(2)} ج.م${codeBadge}`;
            }
        } else {
            if (priceIdInput) priceIdInput.value = '';
            if (unitPriceField) unitPriceField.value = '';
            if (pill) {
                pill.className = 'item-matched-pill text-muted';
                pill.innerHTML = `<i class="fas fa-barcode"></i> السعر المعتمد للعميل`;
            }
        }

        updateTotals();
    }

    function renderDropdown(row, matches, targetInput) {
        let dropdown = row.querySelector('.price-dropdown');
        if (!dropdown) {
            dropdown = document.createElement('div');
            dropdown.className = 'price-dropdown';
            const wrapper = targetInput.closest('.product-input-wrapper') || targetInput.parentElement;
            wrapper.appendChild(dropdown);
        }

        dropdown.innerHTML = '';

        if (!matches || matches.length === 0) {
            dropdown.style.display = 'none';
            return;
        }

        matches.forEach(item => {
            const itemDiv = document.createElement('div');
            itemDiv.className = 'price-dropdown-item';
            
            const leftSide = document.createElement('div');
            leftSide.style.display = 'flex';
            leftSide.style.alignItems = 'center';
            leftSide.style.gap = '8px';

            if (item.product_code) {
                const codeTag = document.createElement('span');
                codeTag.className = 'item-code-tag';
                codeTag.innerHTML = `<i class="fas fa-barcode"></i> ${item.product_code}`;
                leftSide.appendChild(codeTag);
            }

            const titleSpan = document.createElement('span');
            titleSpan.className = 'item-title';
            titleSpan.textContent = item.item_name;
            leftSide.appendChild(titleSpan);

            const priceSpan = document.createElement('span');
            priceSpan.className = 'item-price-tag';
            priceSpan.innerHTML = `${parseFloat(item.price_per_unit).toFixed(2)} <small style="font-size: 0.75rem;">ج.م</small>`;

            itemDiv.appendChild(leftSide);
            itemDiv.appendChild(priceSpan);

            itemDiv.addEventListener('mousedown', function (e) {
                e.preventDefault(); // يمنع فقدان التركيز قبل الاختيار
                applySelectedPrice(row, item);
                const nextField = row.querySelector('.sacks') || row.querySelector('.sack-dozens');
                if (nextField) nextField.focus();
            });

            dropdown.appendChild(itemDiv);
        });

        dropdown.style.display = 'block';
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
                (row.querySelector('.product-name-input')?.value ?? '') !== '' ||
                (row.querySelector('.product-code-input')?.value ?? '') !== '';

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

    function bindRowEvents(row) {
        if (!row) return;
        const nameInput = row.querySelector('.product-name-input');
        const codeInput = row.querySelector('.product-code-input');
        const priceIdInput = row.querySelector('.price-id');

        // البحث التلقائي عند كتابة اسم المنتج
        if (nameInput) {
            nameInput.addEventListener('input', function () {
                const val = nameInput.value.trim();
                if (!val) {
                    applySelectedPrice(row, null);
                    return;
                }

                const matches = searchByName(val);
                if (matches.length === 1 && normalizeArabic(matches[0].item_name) === normalizeArabic(val)) {
                    // مطابقة تامة لاسم المنتج
                    applySelectedPrice(row, matches[0]);
                } else if (matches.length > 0) {
                    renderDropdown(row, matches, nameInput);
                    // إذا كان الاسم الحالي لا يطابق أي عنصر معتمد بعد، نلغي price_id حتى يختار
                    const exactCurrent = matches.find(m => m.id === parseInt(priceIdInput.value || 0, 10));
                    if (!exactCurrent) {
                        priceIdInput.value = '';
                    }
                } else {
                    renderDropdown(row, [], nameInput);
                    applySelectedPrice(row, null);
                }
            });

            nameInput.addEventListener('focus', function () {
                const val = nameInput.value.trim();
                if (val) {
                    const matches = searchByName(val);
                    if (matches.length > 0) {
                        renderDropdown(row, matches, nameInput);
                    }
                }
            });

            // دعم لوحة المفاتيح في القائمة
            nameInput.addEventListener('keydown', function (e) {
                const dropdown = row.querySelector('.price-dropdown');
                if (!dropdown || dropdown.style.display === 'none') return;

                const items = dropdown.querySelectorAll('.price-dropdown-item');
                let activeIdx = Array.from(items).findIndex(el => el.classList.contains('active'));

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (activeIdx < items.length - 1) {
                        if (activeIdx >= 0) items[activeIdx].classList.remove('active');
                        items[activeIdx + 1].classList.add('active');
                        items[activeIdx + 1].scrollIntoView({ block: 'nearest' });
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (activeIdx > 0) {
                        items[activeIdx].classList.remove('active');
                        items[activeIdx - 1].classList.add('active');
                        items[activeIdx - 1].scrollIntoView({ block: 'nearest' });
                    }
                } else if (e.key === 'Enter') {
                    if (activeIdx >= 0 && items[activeIdx]) {
                        e.preventDefault();
                        items[activeIdx].dispatchEvent(new MouseEvent('mousedown'));
                    }
                } else if (e.key === 'Escape') {
                    dropdown.style.display = 'none';
                }
            });
        }

        // البحث التلقائي عند كتابة كود المنتج
        if (codeInput) {
            codeInput.addEventListener('input', function () {
                const val = codeInput.value.trim();
                if (!val) {
                    return;
                }

                const matches = searchByCode(val);
                if (matches.length === 1 && (matches[0].product_code || '').trim().toLowerCase() === val.toLowerCase()) {
                    // مطابقة تامة للكود
                    applySelectedPrice(row, matches[0]);
                } else if (matches.length > 0) {
                    renderDropdown(row, matches, nameInput || codeInput);
                } else {
                    renderDropdown(row, [], nameInput || codeInput);
                }
            });

            codeInput.addEventListener('focus', function () {
                const val = codeInput.value.trim();
                if (val) {
                    const matches = searchByCode(val);
                    if (matches.length > 0) {
                        renderDropdown(row, matches, nameInput || codeInput);
                    }
                }
            });
        }

        // تهيئة السعر عند التحميل إذا كان price_id موجوداً
        const initialPriceId = parseInt(priceIdInput?.value || 0, 10);
        if (initialPriceId > 0) {
            const matchedItem = priceList.find(i => i.id === initialPriceId);
            if (matchedItem) {
                applySelectedPrice(row, matchedItem);
            }
        } else if (nameInput && nameInput.value.trim()) {
            const matches = searchByName(nameInput.value.trim());
            if (matches.length === 1) {
                applySelectedPrice(row, matches[0]);
            }
        }

        row.addEventListener('input', function (e) {
            if (
                e.target.name?.startsWith('sack_dozens') ||
                e.target.name?.startsWith('sacks') ||
                e.target.name?.startsWith('pieces') ||
                e.target.name?.startsWith('unit_price')
            ) {
                updateTotals();
            }
        });

        row.addEventListener('change', function (e) {
            if (
                e.target.name?.startsWith('sack_dozens') ||
                e.target.name?.startsWith('sacks') ||
                e.target.name?.startsWith('pieces') ||
                e.target.name?.startsWith('unit_price')
            ) {
                updateTotals();
            }
        });
    }

    function createItemRow(idx) {
        const newRow = document.createElement('div');
        newRow.className = 'item-row';
        newRow.dataset.rowIndex = String(idx);
        newRow.innerHTML = `
            <div class="item-row-header">
                <div class="item-badge-wrap">
                    <span class="item-index-badge"><i class="fas fa-tag"></i> صنف <span class="row-number">${idx + 1}</span></span>
                    <span class="item-matched-pill text-muted"><i class="fas fa-barcode"></i> السعر المعتمد للعميل</span>
                </div>
                <button type="button" class="remove-item" title="حذف هذا الصنف">
                    <i class="fas fa-trash-alt"></i> حذف الصنف
                </button>
            </div>

            <div class="item-row-main" style="display: grid; grid-template-columns: minmax(150px, 1fr) minmax(220px, 2fr); gap: 14px;">
                <div class="item-field item-field-code">
                    <label><i class="fas fa-barcode text-primary"></i> كود المنتج <span class="text-muted" style="font-weight: normal; font-size: 0.8rem;">(بحث بالكود)</span></label>
                    <div class="product-code-wrapper">
                        <input type="text" name="product_code[${idx}]" class="product-code-input" placeholder="أدخل الكود للبحث..." autocomplete="off">
                    </div>
                </div>

                <div class="item-field item-field-name">
                    <label><i class="fas fa-box-open text-primary"></i> اسم المنتج من كشف الأسعار <span class="text-danger">*</span></label>
                    <div class="product-input-wrapper">
                        <input type="text" name="product_name[${idx}]" class="product-name-input" placeholder="اكتب اسم المنتج أو أول كلمة للمطابقة..." required autocomplete="off">
                        <input type="hidden" name="price_id[${idx}]" class="price-id" value="">
                        <div class="price-dropdown" style="display: none;"></div>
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
                    <label><i class="fas fa-coins text-warning"></i> سعر الوحدة</label>
                    <div class="calc-display-wrap">
                        <input type="number" name="unit_price[${idx}]" class="unit-price" readonly tabindex="-1" aria-readonly="true" placeholder="0.00">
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
        const newRow = createItemRow(itemCount);
        itemsDiv.appendChild(newRow);
        bindRowEvents(newRow);
        itemCount++;
        updateTotals();
        updateRowNumbers();
        const newNameInput = newRow.querySelector('.product-name-input');
        if (newNameInput) newNameInput.focus();
    }

    if (itemsDiv) {
        itemsDiv.querySelectorAll('.item-row').forEach((row) => bindRowEvents(row));
        updateRowNumbers();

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
    }

    const addBtn = document.getElementById('add-item');
    if (addBtn) addBtn.addEventListener('click', handleAddItem);

    const addBtnBottom = document.getElementById('add-item-bottom');
    if (addBtnBottom) addBtnBottom.addEventListener('click', handleAddItem);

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

    updateTotals();
})();
