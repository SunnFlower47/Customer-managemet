<style>
    .searchable-select-native {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        opacity: 0 !important;
        pointer-events: none !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: hidden !important;
    }
    .searchable-select-panel {
        position: fixed !important;
        z-index: 9999 !important;
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 0.75rem;
        box-shadow: 0 20px 45px rgba(15, 23, 42, 0.22);
        overflow: hidden;
    }
    .searchable-select-panel.hidden {
        display: none !important;
    }
    .searchable-select-search-icon {
        position: absolute;
        left: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        pointer-events: none;
    }
    .searchable-select-search-input {
        padding-left: 2rem !important;
        padding-right: 2rem !important;
    }
    .searchable-select-search-clear {
        position: absolute;
        right: 0.5rem;
        top: 50%;
        transform: translateY(-50%);
    }
</style>
<script>
(function() {
    if (window.initSearchableSelects) {
        return;
    }

    var activeDropdown = null;

    function closeActiveDropdown() {
        if (!activeDropdown) return;
        activeDropdown.panel.classList.add('hidden');
        activeDropdown.chevron.classList.remove('rotate-180');
        activeDropdown.trigger.setAttribute('aria-expanded', 'false');
        activeDropdown = null;
    }

    function getPlaceholder(selectEl) {
        if (selectEl.dataset.placeholder) {
            return selectEl.dataset.placeholder;
        }
        var emptyOption = selectEl.querySelector('option[value=""]');
        return emptyOption ? emptyOption.textContent.trim() : 'Pilih opsi...';
    }

    function buildSearchableSelect(selectEl) {
        if (!selectEl || selectEl.dataset.searchableInit === '1') {
            return;
        }
        selectEl.dataset.searchableInit = '1';

        var isCompact = selectEl.dataset.size === 'sm';
        var searchPlaceholder = selectEl.dataset.searchPlaceholder || 'Ketik kode atau nama untuk mencari...';
        var hasEmptyOption = !!selectEl.querySelector('option[value=""]');
        var hasError = selectEl.classList.contains('border-red-500');

        var accentMap = {
            purple: 'focus:ring-purple-500 focus:border-purple-500',
            green: 'focus:ring-green-500 focus:border-green-500',
            orange: 'focus:ring-orange-500 focus:border-orange-500',
            blue: 'focus:ring-blue-500 focus:border-blue-500',
            indigo: 'focus:ring-indigo-500 focus:border-indigo-500'
        };
        var accentClasses = accentMap[selectEl.dataset.accent || 'indigo'] || accentMap.indigo;

        var wrapper = document.createElement('div');
        wrapper.className = 'relative searchable-select-wrapper';
        selectEl.parentNode.insertBefore(wrapper, selectEl);
        wrapper.appendChild(selectEl);
        selectEl.classList.add('searchable-select-native');
        selectEl.tabIndex = -1;

        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.className = [
            'w-full flex items-center justify-between gap-2 text-left border rounded-xl text-sm font-medium transition',
            isCompact ? 'px-3 py-2.5 bg-white' : 'px-4 py-3 bg-gray-50 hover:bg-white focus:bg-white',
            hasError ? 'border-red-500' : 'border-gray-200',
            'focus:outline-none focus:ring-2',
            accentClasses
        ].join(' ');

        var labelSpan = document.createElement('span');
        labelSpan.className = 'truncate flex-1';

        var rightControls = document.createElement('span');
        rightControls.className = 'flex items-center gap-1.5 flex-shrink-0';

        var clearBtn = null;
        if (hasEmptyOption && selectEl.dataset.allowClear !== 'false') {
            clearBtn = document.createElement('span');
            clearBtn.role = 'button';
            clearBtn.title = 'Kosongkan pilihan';
            clearBtn.className = 'hidden w-5 h-5 rounded-full items-center justify-center text-gray-400 hover:text-red-600 hover:bg-red-50 transition text-xs cursor-pointer';
            clearBtn.innerHTML = '<i class="fas fa-times"></i>';
            clearBtn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                selectEl.value = '';
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                renderSelected();
                closeActiveDropdown();
            });
            rightControls.appendChild(clearBtn);
        }

        var chevron = document.createElement('i');
        chevron.className = 'fas fa-chevron-down text-xs text-gray-400 transition-transform duration-150';
        rightControls.appendChild(chevron);

        trigger.appendChild(labelSpan);
        trigger.appendChild(rightControls);

        var panel = document.createElement('div');
        panel.className = 'hidden searchable-select-panel';

        var searchWrap = document.createElement('div');
        searchWrap.className = 'p-2 border-b border-gray-100 bg-gray-50';
        var searchInner = document.createElement('div');
        searchInner.className = 'relative';
        var searchIcon = document.createElement('i');
        searchIcon.className = 'fas fa-search text-xs text-gray-400 searchable-select-search-icon';
        var searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.autocomplete = 'off';
        searchInput.placeholder = searchPlaceholder;
        searchInput.className = 'w-full py-2 text-xs sm:text-sm bg-white border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 searchable-select-search-input';

        var searchClearBtn = document.createElement('button');
        searchClearBtn.type = 'button';
        searchClearBtn.className = 'hidden text-gray-400 hover:text-gray-600 text-xs px-1 searchable-select-search-clear';
        searchClearBtn.innerHTML = '<i class="fas fa-times-circle"></i>';
        searchClearBtn.addEventListener('click', function() {
            searchInput.value = '';
            searchClearBtn.classList.add('hidden');
            renderOptions('');
            searchInput.focus();
        });

        searchInner.appendChild(searchIcon);
        searchInner.appendChild(searchInput);
        searchInner.appendChild(searchClearBtn);
        searchWrap.appendChild(searchInner);

        var list = document.createElement('div');
        list.setAttribute('role', 'listbox');
        list.className = 'max-h-60 overflow-y-auto py-1 divide-y divide-gray-50';

        var emptyState = document.createElement('div');
        emptyState.className = 'hidden px-4 py-4 text-center text-xs text-gray-500';
        emptyState.innerHTML = '<i class="fas fa-search mr-1 text-gray-400"></i>Tidak ada data yang cocok';

        panel.appendChild(searchWrap);
        panel.appendChild(list);
        panel.appendChild(emptyState);

        wrapper.appendChild(trigger);
        wrapper.appendChild(panel);

        var highlightedIndex = -1;

        function renderSelected() {
            var selectedOpt = selectEl.options[selectEl.selectedIndex];
            var val = selectEl.value;
            if (selectedOpt && val !== '') {
                labelSpan.textContent = selectedOpt.textContent.trim();
                labelSpan.classList.remove('text-gray-400');
                labelSpan.classList.add('text-gray-900');
                if (clearBtn) {
                    clearBtn.classList.remove('hidden');
                    clearBtn.classList.add('inline-flex');
                }
            } else {
                labelSpan.textContent = getPlaceholder(selectEl);
                labelSpan.classList.remove('text-gray-900');
                labelSpan.classList.add('text-gray-500');
                if (clearBtn) {
                    clearBtn.classList.add('hidden');
                    clearBtn.classList.remove('inline-flex');
                }
            }
        }

        function renderOptions(query) {
            var q = (query || '').toLowerCase().trim();
            var tokens = q ? q.split(/\s+/).filter(Boolean) : [];
            list.innerHTML = '';
            highlightedIndex = -1;

            var visibleCount = 0;
            Array.prototype.forEach.call(selectEl.options, function(opt) {
                var text = opt.textContent.replace(/\s+/g, ' ').trim();
                var extraSearch = (opt.dataset && opt.dataset.search) ? opt.dataset.search : '';
                var haystack = (text + ' ' + extraSearch).toLowerCase();

                var matches = tokens.length === 0 || tokens.every(function(tok) {
                    return haystack.indexOf(tok) !== -1;
                });

                if (!matches) return;
                visibleCount++;

                var item = document.createElement('button');
                item.type = 'button';
                item.setAttribute('role', 'option');
                item.dataset.optionValue = opt.value;
                var isSelected = opt.value === selectEl.value;
                var isDisabled = opt.disabled;

                item.className = [
                    'w-full text-left px-3.5 py-2.5 text-xs sm:text-sm flex items-center justify-between gap-2 transition',
                    isDisabled ? 'text-gray-400 bg-gray-50 cursor-not-allowed' : 'cursor-pointer hover:bg-indigo-50',
                    isSelected ? 'bg-indigo-50 text-indigo-700 font-semibold' : (opt.value === '' ? 'text-gray-500 italic' : 'text-gray-800')
                ].join(' ');
                item.disabled = isDisabled;

                var textSpan = document.createElement('span');
                textSpan.className = 'truncate';
                textSpan.textContent = text;
                item.appendChild(textSpan);

                if (isSelected && opt.value !== '') {
                    var checkIcon = document.createElement('i');
                    checkIcon.className = 'fas fa-check text-xs text-indigo-600 flex-shrink-0';
                    item.appendChild(checkIcon);
                }

                item.addEventListener('click', function() {
                    if (isDisabled) return;
                    var changed = selectEl.value !== opt.value;
                    selectEl.value = opt.value;
                    renderSelected();
                    closeActiveDropdown();
                    if (changed) {
                        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    trigger.focus();
                });

                list.appendChild(item);
            });

            if (visibleCount === 0) {
                emptyState.classList.remove('hidden');
            } else {
                emptyState.classList.add('hidden');
            }
        }

        function positionPanel() {
            var rect = trigger.getBoundingClientRect();
            if (!rect.width && !rect.height) {
                closeActiveDropdown();
                return;
            }
            var spaceBelow = window.innerHeight - rect.bottom;
            var spaceAbove = rect.top;
            panel.style.left = Math.max(8, rect.left) + 'px';
            panel.style.width = Math.min(rect.width, window.innerWidth - 16) + 'px';
            if (spaceBelow < 290 && spaceAbove > spaceBelow) {
                panel.style.top = 'auto';
                panel.style.bottom = Math.max(8, window.innerHeight - rect.top + 4) + 'px';
            } else {
                panel.style.bottom = 'auto';
                panel.style.top = Math.min(window.innerHeight - 60, rect.bottom + 4) + 'px';
            }
        }

        function openDropdown() {
            if (selectEl.disabled) return;
            if (activeDropdown && activeDropdown.panel !== panel) {
                closeActiveDropdown();
            }
            searchInput.value = '';
            searchClearBtn.classList.add('hidden');
            renderOptions('');
            positionPanel();
            panel.classList.remove('hidden');
            chevron.classList.add('rotate-180');
            trigger.setAttribute('aria-expanded', 'true');
            activeDropdown = { wrapper: wrapper, panel: panel, trigger: trigger, chevron: chevron, positionPanel: positionPanel };
            setTimeout(function() {
                searchInput.focus();
            }, 10);
        }

        trigger.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (panel.classList.contains('hidden')) {
                openDropdown();
            } else {
                closeActiveDropdown();
            }
        });

        searchInput.addEventListener('input', function() {
            var val = searchInput.value;
            if (val.length > 0) {
                searchClearBtn.classList.remove('hidden');
            } else {
                searchClearBtn.classList.add('hidden');
            }
            renderOptions(val);
        });

        searchInput.addEventListener('keydown', function(e) {
            var items = Array.prototype.slice.call(list.querySelectorAll('button[role="option"]:not(:disabled)'));
            if (e.key === 'Escape') {
                e.preventDefault();
                closeActiveDropdown();
                trigger.focus();
                return;
            }
            if (!items.length) return;

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                highlightedIndex = (highlightedIndex + 1) % items.length;
                items.forEach(function(el, idx) {
                    el.classList.toggle('bg-indigo-100', idx === highlightedIndex);
                });
                items[highlightedIndex].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                highlightedIndex = (highlightedIndex - 1 + items.length) % items.length;
                items.forEach(function(el, idx) {
                    el.classList.toggle('bg-indigo-100', idx === highlightedIndex);
                });
                items[highlightedIndex].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (highlightedIndex >= 0 && items[highlightedIndex]) {
                    items[highlightedIndex].click();
                } else if (items.length === 1) {
                    items[0].click();
                }
            }
        });

        // Keep native select & UI synchronized when changed via user or JS
        selectEl.addEventListener('change', renderSelected);
        selectEl._syncSearchableUI = renderSelected;

        try {
            var protoDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
            if (protoDesc && protoDesc.configurable) {
                Object.defineProperty(selectEl, 'value', {
                    get: function() {
                        return protoDesc.get.call(this);
                    },
                    set: function(v) {
                        protoDesc.set.call(this, v);
                        renderSelected();
                    }
                });
            }
        } catch (err) {
            // Fallback: callers can use window.syncSearchableSelect(selectEl)
        }

        renderSelected();
    }

    document.addEventListener('click', function(e) {
        if (activeDropdown && !activeDropdown.wrapper.contains(e.target)) {
            closeActiveDropdown();
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && activeDropdown) {
            closeActiveDropdown();
        }
    });

    window.addEventListener('resize', function() {
        if (activeDropdown) {
            activeDropdown.positionPanel();
        }
    });

    window.addEventListener('scroll', function(e) {
        if (activeDropdown && !activeDropdown.panel.contains(e.target)) {
            activeDropdown.positionPanel();
        }
    }, true);

    window.initSearchableSelects = function(root) {
        var container = root || document;
        var selects = container.querySelectorAll('select[data-searchable="true"]');
        Array.prototype.forEach.call(selects, buildSearchableSelect);
    };

    window.syncSearchableSelect = function(target) {
        var el = typeof target === 'string' ? document.querySelector(target) : target;
        if (el && typeof el._syncSearchableUI === 'function') {
            el._syncSearchableUI();
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        window.initSearchableSelects(document);
    });
})();
</script>
