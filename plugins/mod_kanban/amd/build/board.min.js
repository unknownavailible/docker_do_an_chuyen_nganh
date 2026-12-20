define(['core/ajax', 'core/notification', 'mod_kanban/memberwork_helpers'], function(ajax, notification, memberworkHelpers) {
    /**
     * Returns a language string preloaded by strings_for_js() in view.php.
     *
     * @param {string} key String identifier.
     * @param {Object|string} [a] Optional value for {$a} placeholders.
     * @returns {string} Translated string.
     */
    function getString(key, a) {
        return M.util.get_string(key, 'mod_kanban', a);
    }

    return {
        init: function(cmid, kanbanid, autoOpenCardId, currentGroupId, autoOpenSubtaskId, autoOpenCommentId, autoOpenTab) {
            var guide = document.querySelector('.kb-setup');
            if (guide) {
                var prefix = 'mod_kanban.setup.' + cmid + '.' + guide.dataset.setupUser + '.' +
                    guide.dataset.setupGroup + '.';
                var remember = function(key, value) {
                    try {
                        if (value === undefined) {
                            return window.localStorage.getItem(prefix + key);
                        }
                        window.localStorage.setItem(prefix + key, value);
                    } catch (error) {
                        // Private browsing can disable storage. Controls still work for this page.
                    }
                };
                var expanded = remember('open');
                if (expanded !== null && expanded !== undefined) {
                    guide.open = expanded === '1';
                }
                guide.addEventListener('toggle', function() {
                    remember('open', guide.open ? '1' : '0');
                });
                var showGuide = document.querySelector('[data-setup-show]');
                guide.hidden = remember('hidden') === '1';
                showGuide.hidden = !guide.hidden;
                guide.querySelector('[data-setup-hide]').addEventListener('click', function() {
                    remember('hidden', '1');
                    guide.hidden = true;
                    showGuide.hidden = false;
                    showGuide.focus();
                });
                showGuide.addEventListener('click', function() {
                    remember('hidden', '0');
                    showGuide.hidden = true;
                    guide.hidden = false;
                    guide.open = true;
                    guide.querySelector('summary').focus();
                });
                guide.querySelectorAll('[data-setup-skip]').forEach(function(button) {
                    var step = button.closest('[data-step]');
                    var key = step.dataset.step;
                    var skip = button.textContent;
                    var update = function(skipped) {
                        step.classList.toggle('kb-skipped', skipped);
                        button.setAttribute('aria-pressed', String(skipped));
                        button.textContent = skipped ? button.dataset.undo : skip;
                        button.setAttribute('aria-label', button.textContent + ' · ' + step.dataset.label);
                    };
                    update(remember(key) === '1');
                    button.addEventListener('click', function() {
                        var skipped = button.getAttribute('aria-pressed') !== 'true';
                        update(skipped);
                        remember(key, skipped ? '1' : '0');
                    });
                });
            }

            var browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            document.querySelectorAll('[data-kanban-timezone]').forEach(function(label) {
                label.textContent = browserZone;
            });
            var draggedCard = null;
            var restoreDrag = null;
            var isDragging = false;

            // Search and quick filters keep dense course boards scannable without a reload.
            var searchInput = document.getElementById('kanban-search-input');
            var fields = document.querySelectorAll('[data-kb-filter]');
            var clearFilters = document.getElementById('kb-clear-filters');
            var filterCount = document.getElementById('kb-filter-count');
            var dateError = document.getElementById('kb-date-error');
            var filterButtons = document.querySelectorAll('[data-kanban-filter]');
            var filterStatus = document.getElementById('kanban-filter-status');
            var activeFilter = 'all';

            // These dialogs are opened manually, without Bootstrap's focus management.
            var dialogTriggers = new WeakMap();
            function focusDialog(dialog, trigger, first) {
                if (!dialog.contains(document.activeElement)) {
                    dialogTriggers.set(dialog, trigger);
                    (dialog.querySelector(first) || dialog).focus();
                }
            }

            function restoreFocus(dialog) {
                var trigger = dialogTriggers.get(dialog);
                dialogTriggers.delete(dialog);
                if (trigger && trigger.isConnected) {
                    trigger.focus();
                }
            }

            function wrapTab(event, dialog) {
                var controls = Array.from(dialog.querySelectorAll(
                    'button, a[href], input, select, textarea, summary, [tabindex]'
                )).filter(function(element) {
                    return element.tabIndex >= 0 && !element.matches(':disabled') &&
                        element.getClientRects().length && getComputedStyle(element).visibility !== 'hidden';
                });
                var first = controls[0] || dialog;
                var last = controls[controls.length - 1] || dialog;
                if (!controls.includes(event.target) || event.target === (event.shiftKey ? first : last)) {
                    event.preventDefault();
                    (event.shiftKey ? last : first).focus();
                }
            }

            var groupMembersModal = document.getElementById('group-members-modal');
            function closeGroupMembersModal() {
                if (!groupMembersModal) {
                    return;
                }
                groupMembersModal.classList.remove('show');
                groupMembersModal.style.display = 'none';
                restoreFocus(groupMembersModal);
                groupMembersModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('modal-open');
            }

            document.addEventListener('click', function(e) {
                if (e.target.closest && e.target.closest('.btn-view-group-members') && groupMembersModal) {
                    groupMembersModal.style.display = 'block';
                    groupMembersModal.classList.add('show');
                    groupMembersModal.setAttribute('aria-hidden', 'false');
                    focusDialog(groupMembersModal, e.target.closest('.btn-view-group-members'), '.btn-close');
                    document.body.classList.add('modal-open');
                    return;
                }
                if (
                    (e.target.closest && e.target.closest('#group-members-modal [data-group-members-dismiss]')) ||
                    (groupMembersModal && e.target === groupMembersModal)
                ) {
                    closeGroupMembersModal();
                }
            });

            function normalizePersonName(value) {
                return value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                    .replace(/đ/g, 'd').trim().replace(/\s+/g, ' ');
            }

            function setupPicker(prefix) {
                var list = document.getElementById(prefix + 'card-assignee-input');
                if (!list) { return function() {}; }
                var root = list.closest('.kb-picker');
                var search = root.querySelector('input[type="search"]');
                var team = (!prefix && document.getElementById('kb-assign-group')) || root.querySelector('[data-team]');
                var all = root.querySelector('[data-all]');
                var clear = root.querySelector('[data-clear]');
                var chips = root.querySelectorAll('[data-scope]');
                var scope = 'all';
                var people = Array.from(list.querySelectorAll('[data-groups]')).map(function(row) {
                    var box = row.querySelector('input');
                    return {
                        row: row,
                        box: box,
                        name: normalizePersonName(row.querySelector('label').textContent),
                        groups: row.dataset.groups ? row.dataset.groups.split(',') : []
                    };
                });

                function render() {
                    var query = normalizePersonName(search.value);
                    var group = team && team.value;
                    var total = 0;
                    var matches = 0;
                    var checked = 0;
                    var groupSize = 0;
                    var eligible = 0;
                    var selected = 0;
                    people.forEach(function(person) {
                        var active = person.box.checked;
                        var inGroup = !group || (group === 'none' ? !person.groups.some(function(id) { return id !== 'team'; }) : person.groups.includes(group));
                        if (active) { total++; }
                        if (inGroup) { groupSize++; }
                        var match = inGroup && person.name.includes(query);
                        if (match) {
                            eligible++;
                            if (active) { selected++; }
                        }
                        person.row.hidden = !match || (scope === 'yes' && !active) || (scope === 'no' && active);
                        if (!person.row.hidden) {
                            matches++;
                            if (active) { checked++; }
                        }
                    });
                    root.querySelector('[data-tally]').textContent = total + '/' + (team && team.id === 'kb-assign-group' ? groupSize : people.length);
                    root.querySelector('[data-yes]').textContent = selected;
                    root.querySelector('[data-no]').textContent = eligible - selected;
                    root.querySelector('[data-matches]').textContent = matches;
                    root.querySelector('[data-empty]').hidden = matches > 0 || !people.length;
                    chips.forEach(function(chip) {
                        chip.setAttribute('aria-pressed', String(chip.dataset.scope === scope));
                    });
                    all.disabled = matches === 0;
                    all.checked = matches > 0 && checked === matches;
                    all.indeterminate = checked > 0 && checked < matches;
                    clear.disabled = checked === 0;
                }

                function filter() {
                    list.scrollTop = 0;
                    render();
                }

                // Change only the current results before reapplying the selection filter.
                function bulk(value) {
                    people.forEach(function(person) {
                        if (!person.row.hidden) { person.box.checked = value; }
                    });
                    render();
                }

                search.addEventListener('input', filter);
                if (team && team.id !== 'kb-assign-group') {
                    team.addEventListener('change', filter);
                }
                chips.forEach(function(chip) {
                    chip.addEventListener('click', function() {
                        scope = chip.dataset.scope;
                        filter();
                    });
                });
                list.addEventListener('change', render);
                all.addEventListener('change', function() { bulk(all.checked); });
                clear.addEventListener('click', function() { bulk(false); });

                return function(ids) {
                    var chosen = new Set(ids);
                    scope = 'all';
                    search.value = '';
                    if (team && team.id !== 'kb-assign-group') { team.value = ''; }
                    people.forEach(function(person) {
                        person.box.checked = chosen.has(person.box.value);
                    });
                    filter();
                };
            }

            var resetCreatePicker = setupPicker('');
            var resetEditPicker = setupPicker('edit-');

            // The board filter only supplies the default. Each dialog owns its recipient list and retry key.
            var targets = document.getElementById('kb-targets');
            var mode = document.getElementById('kb-assign-mode');
            var group = document.getElementById('kb-assign-group');
            var requestId;
            function selectedTargets() {
                if (mode.value === 'bulk') {
                    return Array.from(targets.querySelectorAll('[data-bulk] input[data-version]:checked:not(:disabled)'));
                }
                return group.value ? [group.options[group.selectedIndex]] : [];
            }

            function refreshTargets() {
                var bulk = mode.value === 'bulk';
                var chosen = selectedTargets();
                var missingLeader = mode.value === 'whole' && chosen.length && chosen[0].dataset.leader === '0';
                targets.querySelector('[data-single]').hidden = bulk;
                targets.querySelectorAll('[data-summary]').forEach(function(row) {
                    row.hidden = row.dataset.summary !== group.value;
                });
                var bulkList = targets.querySelector('[data-bulk]');
                if (bulkList) {
                    bulkList.hidden = !bulk;
                    var toggle = targets.querySelector('[data-select-all]');
                    var count = bulkList.querySelectorAll('input[data-version]:not(:disabled)').length;
                    toggle.disabled = !count;
                    toggle.checked = bulk && count > 0 && chosen.length === count;
                    toggle.indeterminate = bulk && chosen.length > 0 && chosen.length < count;
                }
                document.getElementById('kb-create-people').hidden = mode.value !== 'people' || !group.value;
                targets.querySelector('[data-preview]').textContent = missingLeader ? getString('assignneedleader') :
                    (mode.value === 'people' ? '' : getString('assignpreview', String(chosen.length)));
            }

            function resetTargets() {
                if (!targets) { return; }
                requestId = Array.from(window.crypto.getRandomValues(new Uint8Array(12)), function(byte) {
                    return byte.toString(16).padStart(2, '0');
                }).join('');
                mode.value = 'people';
                group.selectedIndex = Array.from(group.options).findIndex(function(option) {
                    return option.defaultSelected;
                });
                if (group.selectedIndex < 0) { group.selectedIndex = 0; }
                targets.querySelectorAll('input').forEach(function(box) { box.checked = false; });
                targets.querySelector('[data-cleared]').textContent = '';
                refreshTargets();
            }

            if (targets) {
                targets.addEventListener('change', function(event) {
                    if (event.target === mode || event.target === group) {
                        var hadSelection = document.querySelector('#card-assignee-input input:checked');
                        resetCreatePicker([]);
                        targets.querySelector('[data-cleared]').textContent = hadSelection ? getString('assigncleared') : '';
                    } else if (event.target.hasAttribute('data-select-all')) {
                        targets.querySelectorAll('input[data-version]:not(:disabled)').forEach(function(box) {
                            box.checked = event.target.checked;
                        });
                    }
                    refreshTargets();
                });
            }

            var finalSubmissionModal = document.getElementById('modalFinalSubmission');
            var finalSubmissionGroupId = 0;
            function orderCardListByPinAndPosition(list) {
                var cards = Array.from(list.querySelectorAll('.kanban-card'));
                cards.sort(function(left, right) {
                    var pinDifference = parseInt(right.dataset.pinned || '0', 10) -
                        parseInt(left.dataset.pinned || '0', 10);
                    if (pinDifference) {
                        return pinDifference;
                    }
                    var positionDifference = parseInt(left.dataset.sortorder || '0', 10) -
                        parseInt(right.dataset.sortorder || '0', 10);
                    return positionDifference || parseInt(left.dataset.cardid, 10) - parseInt(right.dataset.cardid, 10);
                });
                cards.forEach(function(card) {
                    list.appendChild(card);
                });
            }

            document.addEventListener('click', function(e) {
                var pinButton = e.target.closest && e.target.closest('.btn-toggle-card-pin');
                if (!pinButton) {
                    return;
                }
                e.preventDefault();
                e.stopImmediatePropagation();
                pinButton.disabled = true;
                ajax.call([{
                    methodname: 'mod_kanban_toggle_card_pin',
                    args: {
                        cardid: parseInt(pinButton.dataset.cardid, 10),
                        expectedmodified: Number(pinButton.closest('.kanban-card').dataset.timemodifiedraw),
                        cmid: parseInt(cmid, 10)
                    }
                }])[0].done(function(response) {
                    if (!response.status) {
                        pinButton.disabled = false;
                        notification.addNotification({
                            message: getString('pin_error'),
                            type: 'error'
                        });
                        return;
                    }

                    var card = pinButton.closest('.kanban-card');
                    setModified(card.dataset.cardid, response.modified);
                    var pinned = Boolean(response.pinned);
                    card.dataset.pinned = pinned ? '1' : '0';
                    card.classList.toggle('kanban-card-pinned', pinned);
                    pinButton.setAttribute('aria-pressed', pinned ? 'true' : 'false');
                    pinButton.setAttribute('aria-label', getString(pinned ? 'unpin_card' : 'pin_card'));
                    pinButton.title = getString(pinned ? 'unpin_card' : 'pin_card');
                    pinButton.classList.toggle('text-primary', pinned);
                    pinButton.classList.toggle('text-muted', !pinned);
                    var indicator = card.querySelector('.kanban-card-pin-indicator');
                    if (indicator) {
                        indicator.hidden = !pinned;
                    }
                    orderCardListByPinAndPosition(card.closest('.kb-list'));
                    pinButton.disabled = false;
                }).fail(function(error) {
                    pinButton.disabled = false;
                    notification.exception(error);
                });
            });

            function closeFinalSubmissionModal() {
                if (!finalSubmissionModal) {
                    return;
                }
                finalSubmissionModal.style.display = 'none';
                restoreFocus(finalSubmissionModal);
                finalSubmissionModal.classList.remove('show');
                finalSubmissionModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('modal-open');
                var backdrop = document.getElementById('final-submission-backdrop');
                if (backdrop) {
                    backdrop.remove();
                }
            }

            document.addEventListener('click', function(e) {
                var openFinalSubmissionButton = e.target.closest && e.target.closest('.btn-open-final-submission');
                if (openFinalSubmissionButton) {
                    finalSubmissionGroupId = parseInt(
                        openFinalSubmissionButton.dataset.finalSubmissionGroupid || '0',
                        10
                    );
                    finalSubmissionModal = document.getElementById('modalFinalSubmission');
                    if (finalSubmissionModal) {
                        finalSubmissionModal.style.display = 'block';
                        finalSubmissionModal.classList.add('show');
                        finalSubmissionModal.setAttribute('aria-hidden', 'false');
                        focusDialog(finalSubmissionModal, openFinalSubmissionButton, '#final-submission-files');
                        document.body.classList.add('modal-open');
                        if (!document.getElementById('final-submission-backdrop')) {
                            var backdrop = document.createElement('div');
                            backdrop.id = 'final-submission-backdrop';
                            backdrop.className = 'modal-backdrop fade show';
                            document.body.appendChild(backdrop);
                        }
                    }
                    return;
                }
                if (
                    (e.target.closest && e.target.closest('[data-final-submission-close]')) ||
                        (finalSubmissionModal && e.target === finalSubmissionModal)
                ) {
                    closeFinalSubmissionModal();
                    return;
                }

                var submitFinalButton = e.target.closest && e.target.closest('#btn-submit-final-files');
                if (!submitFinalButton) {
                    return;
                }
                var input = document.getElementById('final-submission-files');
                var message = document.getElementById('final-submission-message');
                if (!input || !input.files || !input.files.length || !message) {
                    if (message) {
                        message.className = 'alert alert-danger mt-3 mb-0';
                        message.textContent = getString('error_upload_empty');
                    }
                    return;
                }

                var formData = new FormData();
                formData.append('cmid', cmid);
                formData.append('groupid', finalSubmissionGroupId);
                formData.append('sesskey', M.cfg.sesskey);
                Array.from(input.files).forEach(function(file) {
                    formData.append('finalfiles[]', file);
                });
                submitFinalButton.disabled = true;
                function showUploadError(reason) {
                    message.className = 'alert alert-danger mt-3 mb-0';
                    message.textContent = reason || getString('errorgeneric');
                    submitFinalButton.disabled = false;
                }
                fetch(M.cfg.wwwroot + '/mod/kanban/upload_final_submission.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin'
                }).then(function(response) {
                    return response.json().then(function(data) {
                        if (!response.ok || !data.status) {
                            showUploadError(data.status === false && typeof data.message === 'string' ? data.message : '');
                            return;
                        }
                        message.className = 'alert alert-success mt-3 mb-0';
                        message.textContent = data.message;
                        window.location.reload();
                    });
                }).catch(function() {
                    showUploadError();
                });
            });


            function applyBoardFilters() {
                var query = normalizePersonName(searchInput ? searchInput.value : '');
                var values = {};
                fields.forEach(function(field) {
                    if (field.value) {
                        values[field.dataset.kbFilter] = field.value;
                    }
                });
                var count = Object.keys(values).length;
                if (filterCount) {
                    filterCount.textContent = count ? '(' + count + ')' : '';
                }
                if (dateError) {
                    dateError.hidden = !(values.from && values.to && values.from > values.to);
                }
                var visible = 0;
                document.querySelectorAll('.kanban-card').forEach(function(card) {
                    var data = card.dataset;
                    var matchesSearch = !query || normalizePersonName([data.title, data.description, data.assignees]
                        .join(' ')).includes(query);
                    var matchesFields = (!values.person || (data.assigneeids || '').split(',').includes(values.person)) &&
                        (!values.state || data.filterState === values.state) &&
                        (!values.priority || data.priority === values.priority) &&
                        (!values.from || (data.dueDay && data.dueDay >= values.from)) &&
                        (!values.to || (data.dueDay && data.dueDay <= values.to));
                    var matchesQuick = activeFilter === 'all' ||
                        (activeFilter === 'mine' && card.dataset.mine === '1') ||
                        (activeFilter === 'soon' && card.dataset.soon === '1') ||
                        (activeFilter === 'overdue' && card.dataset.overdue === '1') ||
                        (activeFilter === 'unassigned' && card.dataset.unassigned === '1');
                    card.hidden = !(matchesSearch && matchesFields && matchesQuick);
                    if (!card.hidden) {
                        visible++;
                    }
                });
                var hasActiveFilter = Boolean(query || count || activeFilter !== 'all');
                document.querySelectorAll('.kb-lane').forEach(function(column) {
                    var hideEmpty = hasActiveFilter && !column.querySelector('.kanban-card:not([hidden])');
                    column.classList.toggle('is-empty-filtered', hideEmpty);
                });
                if (filterStatus) {
                    filterStatus.textContent = getString('visiblecards', visible);
                }
            }

            if (searchInput) {
                searchInput.addEventListener('input', applyBoardFilters);
            }
            fields.forEach(function(field) {
                field.addEventListener('change', applyBoardFilters);
            });
            if (clearFilters) {
                clearFilters.addEventListener('click', function() {
                    searchInput.value = '';
                    fields.forEach(function(field) {
                        field.value = '';
                    });
                    document.querySelector('[data-kanban-filter="all"]').click();
                    searchInput.focus();
                });
            }
            filterButtons.forEach(function(button) {
                button.addEventListener('click', function() {
                    activeFilter = this.dataset.kanbanFilter;
                    filterButtons.forEach(function(item) {
                        var selected = item === button;
                        item.classList.toggle('active', selected);
                        item.setAttribute('aria-pressed', selected ? 'true' : 'false');
                    });
                    applyBoardFilters();
                });
            });
            applyBoardFilters();

            // ==========================================
            // 1. DRAG & DROP CARDS
            // ==========================================
            document.querySelectorAll('.kanban-card').forEach(function(card) {
                card.addEventListener('keydown', function(e) {
                    if (e.target !== this) { return; }
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        openDetailModal(this);
                    }
                });
                card.addEventListener('dragstart', function(e) {
                    isDragging = true;
                    draggedCard = this;
                    var origin = card.parentNode;
                    var next = card.nextSibling;
                    restoreDrag = function() {
                        origin.insertBefore(card, next && next.parentNode === origin ? next : null);
                    };
                    this.classList.add('dragging');
                    e.dataTransfer.setData('text/plain', this.dataset.cardid);
                });

                card.addEventListener('dragend', function() {
                    this.classList.remove('dragging');
                    if (restoreDrag) {
                        restoreDrag();
                        restoreDrag = null;
                    }
                    draggedCard = null;
                    setTimeout(function() {
                        isDragging = false;
                    }, 100);
                });
            });

            // Drop zones (columns).
            document.querySelectorAll('.kanban-card-list').forEach(function(column) {
                column.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    this.classList.add('dragover');
                    if (draggedCard) {
                        var groupId = draggedCard.dataset.groupid || '0';
                        var isPinned = draggedCard.dataset.pinned === '1';
                        var otherCards = Array.from(this.querySelectorAll('.kanban-card:not(.dragging)'));
                        var groupCards = otherCards.filter(function(card) {
                            return (card.dataset.groupid || '0') === groupId;
                        });
                        var samePositionCards = groupCards.filter(function(card) {
                            return (card.dataset.pinned === '1') === isPinned;
                        });
                        var afterElement = samePositionCards
                            .find(function(card) {
                                var rect = card.getBoundingClientRect();
                                return e.clientY < rect.top + rect.height / 2;
                            });
                        if (afterElement) {
                            this.insertBefore(draggedCard, afterElement);
                        } else if (isPinned) {
                            var firstUnpinned = groupCards.find(function(card) {
                                return card.dataset.pinned !== '1';
                            });
                            var lastGroupCard = groupCards[groupCards.length - 1];
                            var nextCard = lastGroupCard && lastGroupCard.nextElementSibling;
                            if (firstUnpinned) {
                                this.insertBefore(draggedCard, firstUnpinned);
                            } else if (nextCard && nextCard !== draggedCard) {
                                this.insertBefore(draggedCard, nextCard);
                            } else if (!nextCard) {
                                this.appendChild(draggedCard);
                            }
                        } else if (samePositionCards.length) {
                            var lastPositionCard = samePositionCards[samePositionCards.length - 1];
                            var nextPositionCard = lastPositionCard.nextElementSibling;
                            if (nextPositionCard && nextPositionCard !== draggedCard) {
                                this.insertBefore(draggedCard, nextPositionCard);
                            } else if (!nextPositionCard) {
                                this.appendChild(draggedCard);
                            }
                        } else if (groupCards.length) {
                            var lastGroupCardWithoutPeers = groupCards[groupCards.length - 1];
                            var nextGroupCard = lastGroupCardWithoutPeers.nextElementSibling;
                            if (nextGroupCard && nextGroupCard !== draggedCard) {
                                this.insertBefore(draggedCard, nextGroupCard);
                            } else if (!nextGroupCard) {
                                this.appendChild(draggedCard);
                            }
                        } else {
                            this.appendChild(draggedCard);
                        }
                    }
                });

                column.addEventListener('dragleave', function() {
                    this.classList.remove('dragover');
                });

                column.addEventListener('drop', function(e) {
                    e.preventDefault();
                    this.classList.remove('dragover');
                    if (draggedCard) {
                        var targetColumnId = this.dataset.columnid;
                        var cardId = draggedCard.dataset.cardid;
                        var groupId = draggedCard.dataset.groupid;
                        var newPosition = Array.from(this.querySelectorAll('.kanban-card')).filter(function(card) {
                            return card.dataset.groupid === groupId;
                        }).indexOf(draggedCard);

                        var restore = restoreDrag;
                        restoreDrag = null;
                        var target = this;
                        function undoMove() {
                            restore();
                            if (placeholder && !target.querySelector('.kanban-card')) {
                                target.appendChild(placeholder);
                            }
                        }
                        var placeholder = this.querySelector('.empty-column-placeholder');
                        if (placeholder) {
                            placeholder.remove();
                        }

                        ajax.call([{
                            methodname: 'mod_kanban_move_card',
                            args: {
                                cardid: parseInt(cardId),
                                targetcolumnid: parseInt(targetColumnId),
                                cmid: parseInt(cmid),
                                expectedmodified: Number(draggedCard.dataset.timemodifiedraw),
                                newposition: newPosition
                            }
                        }])[0].done(function(response) {
                            if (response.status) {
                                window.location.reload();
                            } else {
                                undoMove();
                            }
                        }).fail(function(error) {
                            undoMove();
                            notification.exception(error);
                        });
                    }
                });
            });

            // ==========================================
            // 2. ADD CARD MODAL
            // ==========================================
            var createTrigger;
            var modal = document.getElementById('modalAddCard');
            var errorAlert = document.getElementById('card-error-alert');
            var attachmentsInput = document.getElementById('card-attachments-input');

            /**
             * Opens the card creation modal for a column.
             *
             * @param {number} columnId Column identifier.
             */
            function openModal(columnId) {
                // re-query modal in case it wasn't in DOM at init time
                modal = document.getElementById('modalAddCard');
                if (!modal) {
                    return;
                }
                var colInput = document.getElementById('card-column-id');
                if (colInput) {
                    colInput.value = columnId;
                }
                document.getElementById('card-title-input').value = '';
                document.getElementById('card-desc-input').value = '';
                document.getElementById('card-duedate-input').value = '';
                document.getElementById('card-url-input').value = '';
                attachmentsInput = document.getElementById('card-attachments-input');
                if (attachmentsInput) {
                    attachmentsInput.value = '';
                }
                resetTargets();
                resetCreatePicker([]);
                if (errorAlert) {
                    errorAlert.classList.add('d-none');
                    errorAlert.innerText = '';
                }

                // Show the modal and its backdrop.
                modal.style.display = 'block';
                modal.classList.add('show');
                modal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('modal-open');
                document.getElementById('card-title-input').focus();

                var backdrop = document.getElementById('custom-modal-backdrop');
                if (!backdrop) {
                    backdrop = document.createElement('div');
                    backdrop.id = 'custom-modal-backdrop';
                    backdrop.className = 'modal-backdrop fade show';
                    document.body.appendChild(backdrop);
                }
            }

            /**
             * Closes the card creation modal.
             */
            function closeModal() {
                if (!modal) {
                    return;
                }
                modal.style.display = 'none';
                modal.classList.remove('show');
                modal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('modal-open');
                var backdrop = document.getElementById('custom-modal-backdrop');
                if (backdrop) {
                    backdrop.remove();
                }
                if (createTrigger) {
                    createTrigger.focus();
                }
            }

            // ==========================================
            // CARD DETAIL MODAL
            // ==========================================
            var detailModal = null;
            var currentContribution = null;

            /**
             * Opens the detail modal and loads card activity.
             *
             * @param {HTMLElement} cardElement Card element.
             */
            function selectPane(name) {
                var tabs = detailModal.querySelectorAll('[data-contrib-tab]');
                var selected = Array.from(tabs).find(function(tab) {
                    return tab.dataset.contribTab === name;
                }) || tabs[0];
                tabs.forEach(function(tab) {
                    tab.classList.toggle('active', tab === selected);
                    tab.setAttribute('aria-pressed', String(tab === selected));
                });
                detailModal.querySelectorAll('[data-kb-pane]').forEach(function(pane) {
                    pane.hidden = pane.dataset.kbPane !== selected.dataset.contribTab;
                });
            }

            function updateReviewOption(blocked) {
                var select = document.getElementById('detail-workflow-state');
                var approve = document.getElementById('detail-approve');
                if (approve) { approve.disabled = blocked; }
                if (!select) { return; }
                select.querySelectorAll('option[value="review"], option[value="completed"]').forEach(function(option) {
                    option.disabled = blocked;
                });
                var submit = document.getElementById('detail-progress-submit');
                if (submit) { submit.disabled = select.value === 'review' && blocked; }
                var hint = document.getElementById('kb-review-blocked');
                if (hint) { hint.hidden = !blocked || select.value !== 'review' || select.classList.contains('d-none'); }
            }

            function refreshCardFiles(cardElement) {
                var cardId = cardElement.dataset.cardid;
                var attachmentsEl = document.getElementById('detail-card-attachments');
                ajax.call([{
                    methodname: 'mod_kanban_get_card_files',
                    args: {cardid: parseInt(cardId), cmid: parseInt(cmid)}
                }])[0].done(function(response) {
                    if (!attachmentsEl || detailModal.dataset.cardid !== cardId) {
                        return;
                    }
                    var coverSlot = cardElement.querySelector('.kb-cover-slot');
                    if (coverSlot) {
                        coverSlot.textContent = '';
                        var cover = (response.files || []).find(function(file) { return file.iscover; });
                        if (cover) {
                            var image = document.createElement('img');
                            image.className = 'kb-cover';
                            image.draggable = false;
                            image.alt = '';
                            image.src = cover.url;
                            coverSlot.appendChild(image);
                        }
                    }
                    if (!response.files || !response.files.length) {
                        attachmentsEl.innerHTML = '<span class="text-muted">' + getString('nofiles') + '</span>';
                        return;
                    }
                    attachmentsEl.innerHTML = response.files.map(function(file) {
                        var deleteButton = '';
                        if (file.candelete) {
                            deleteButton = '<button type="button" class="btn btn-link btn-sm text-danger p-0 ms-2 ' +
                            'delete-card-file" data-filehash="' + escapeHtml(file.hash) + '" data-cardid="' +
                            cardId + '" title="' + getString('deletefile') + '"><i class="fa fa-trash"></i></button>';
                        }
                        var fileLabel = file.filearea === 'submission_files' ? getString('submissionfile') : getString('taskfile');
                        var preview = /\.(png|jpe?g|webp)$/i.test(file.filename) ?
                            '<img class="kb-cover" alt="" loading="lazy" src="' + escapeHtml(file.url) + '">' : '';
                        if (file.cancover) {
                            preview += '<button type="button" class="btn btn-sm btn-link p-0 kb-change-cover" ' +
                                'data-filehash="' + escapeHtml(file.hash) + '" data-remove="' + (file.iscover ? '1' : '0') +
                                '"><i class="fa fa-picture-o" aria-hidden="true"></i> ' +
                                escapeHtml(getString(file.iscover ? 'removecover' : 'setcover')) + '</button>';
                        }
                        return preview + '<div class="kanban-file-row border-bottom py-2">' +
                            '<a href="' + escapeHtml(file.url) + '" target="_blank" ' +
                            'class="kanban-file-name text-primary text-decoration-underline">' +
                            escapeHtml(file.filename) + '</a><small class="kanban-file-kind text-muted">' +
                            escapeHtml(fileLabel) + ' (' + (file.size || 0) + ' bytes)</small>' +
                            '<span class="kanban-file-actions">' + deleteButton + '</span></div>';
                    }).join('');
                }).fail(function() {
                    if (attachmentsEl && detailModal.dataset.cardid === cardId) {
                        attachmentsEl.innerHTML = '<span class="text-muted">' + getString('fileloaderror') + '</span>';
                    }
                });
            }

            function openDetailModal(cardElement, pane) {
                if (isDragging) {
                    return;
                }

                detailModal = document.getElementById('modalCardDetail');
                if (!detailModal) {
                    return;
                }

                var cardId = cardElement.dataset.cardid;
                if (detailModal.dataset.cardid !== cardId) {
                    currentContribution = null;
                    detailModal.querySelectorAll('textarea, input').forEach(function(field) {
                        field.value = '';
                    });
                    ['kb-team-progress', 'kb-review-summary', 'detail-action-message', 'detail-contribution-message']
                        .forEach(function(id) {
                            var element = document.getElementById(id);
                            if (element) { element.textContent = ''; }
                        });
                }
                var childDue = document.getElementById('detail-subtask-duedate');
                if (childDue) {
                    childDue.max = timestampToDatetimeLocal(Number(cardElement.dataset.duedate || 0));
                }
                var workForm = document.getElementById('detail-memberwork-create');
                if (workForm) {
                    workForm.open = false;
                    workForm.querySelectorAll('input, textarea, select').forEach(function(field) {
                        field.value = field.id === 'detail-subtask-weight' ? '1' : '';
                    });
                }
                var addWork = document.getElementById('detail-subtask-add');
                if (addWork) {
                    delete addWork.dataset.editSubtaskid;
                    addWork.textContent = addWork.dataset.create;
                }
                detailModal.dataset.cardid = cardId;
                detailModal.dataset.workversion = cardElement.dataset.timemodifiedraw || '0';
                detailModal.dataset.modified = cardElement.dataset.timemodifiedraw || '0';
                document.getElementById('kb-context').textContent = cardElement.dataset.group || '';
                var decision = detailModal.querySelector('.kb-decision');
                var reviewing = cardElement.dataset.confirm === '1' && !!decision;
                detailModal.classList.toggle('kb-reviewing', reviewing);
                if (decision) {
                    decision.hidden = !reviewing;
                    var reviewNote = document.getElementById('kb-review-note');
                    if (reviewNote) { reviewNote.value = ''; }
                }
                selectPane(pane || 'overview');
                detailModal.querySelector('.modal-body').scrollTop = 0;
                loadContribution(cardId);
                var commentsEl = document.getElementById('detail-card-comments');
                var historyEl = document.getElementById('detail-card-history');
                var attachmentsEl = document.getElementById('detail-card-attachments');
                commentsEl.innerHTML = '<div class="text-muted">' + getString('loading') + '</div>';
                if (historyEl) {
                    historyEl.innerHTML = '';
                }
                if (attachmentsEl) {
                    attachmentsEl.innerHTML = '<div class="text-muted">' + getString('loadingattachments') + '</div>';
                }
                ajax.call([{
                    methodname: 'mod_kanban_get_card_activity',
                    args: {cardid: parseInt(cardId), cmid: parseInt(cmid)}
                }])[0].done(function(activity) {
                    if (detailModal.dataset.cardid !== cardId) { return; }
                    commentsEl.innerHTML = activity.comments.length ? activity.comments.map(function(item) {
                        return '<div data-comment-id="' + parseInt(item.id, 10) + '" class="kb-comment"><span class="kb-avatar">' +
                            escapeHtml(item.author.slice(0, 1)) + '</span><strong>' + escapeHtml(item.author) + '</strong>' +
                            '<small class="text-muted ms-2">' + escapeHtml(item.timecreated) + '</small><div>' +
                            escapeHtml(item.comment) + '</div></div>';
                    }).join('') : '<div class="text-muted">' + getString('nocomments') + '</div>';
                    if (autoOpenCommentId) {
                        var reviewComment = commentsEl.querySelector('[data-comment-id="' + parseInt(autoOpenCommentId, 10) + '"]');
                        if (reviewComment) {
                            reviewComment.scrollIntoView({behavior: 'smooth', block: 'center'});
                            reviewComment.classList.add('border-primary', 'bg-light');
                        }
                    }
                    if (historyEl) {
                        historyEl.innerHTML = activity.history.length ? activity.history.map(function(item) {
                            return '<div class="border-bottom py-2"><strong>' + escapeHtml(item.author) + '</strong> ' +
                                escapeHtml(item.details || item.action) + '<small class="text-muted d-block">' +
                                escapeHtml(item.timecreated) + '</small></div>';
                        }).join('') : '<div class="text-muted">' + getString('nohistory') + '</div>';
                    }
                }).fail(function() {
                    commentsEl.innerHTML = '<div class="text-danger">' + getString('activityloaderror') + '</div>';
                });

                refreshCardFiles(cardElement);
                var titleEl = cardElement.querySelector('.fw-bold.text-dark');
                var descEl = cardElement.querySelector('.text-muted.small.text-truncate');
                var title = titleEl ? titleEl.textContent.trim() : getString('notitle');
                var desc = descEl ? descEl.textContent.trim() : getString('nodesc');

                // Read the due date from the card element.
                var duedateText = '';
                var alertClass = 'd-none';
                var alertText = '';

                var dueDateContainer = cardElement.querySelector('.mt-2.pt-2.border-top');
                if (dueDateContainer && dueDateContainer.querySelector('.badge.bg-danger')) {
                    duedateText = dueDateContainer.querySelector('.badge.bg-danger').textContent.trim();
                    alertClass = '';
                    alertText = getString('overduealert');
                } else if (dueDateContainer && dueDateContainer.querySelector('.badge.bg-warning')) {
                    duedateText = dueDateContainer.querySelector('.badge.bg-warning').textContent.trim();
                    alertClass = '';
                    alertText = getString('duesoonalert');
                } else if (dueDateContainer && dueDateContainer.querySelector('small.text-muted')) {
                    duedateText = dueDateContainer.querySelector('small.text-muted').textContent.trim();
                }

                // Fill the modal with the card data.
                document.getElementById('detail-card-title').textContent = title;
                document.getElementById('detail-card-desc').textContent = desc || getString('nodesc');
                document.getElementById('detail-card-assignee').textContent =
                    cardElement.dataset.assignees || getString('dashboard_unassigned');
                var leaderLabel = document.getElementById('detail-card-group-leader');
                if (leaderLabel) {
                    leaderLabel.textContent = cardElement.dataset.groupleadername
                        ? getString('group_leader_display', cardElement.dataset.groupleadername) : '';
                }
                var memberworkCreate = document.getElementById('detail-memberwork-create');
                if (memberworkCreate) {
                    // Keep hidden until the server returns the authoritative permission.
                    memberworkCreate.classList.add('d-none');
                }
                var next = cardElement.dataset.next || '';
                var editable = cardElement.dataset.editable === '1';
                var submitting = next === 'review';
                var showFile = submitting || editable;
                var commentInput = document.getElementById('detail-card-comment-input');
                if (commentInput) {
                    commentInput.closest('.input-group').hidden = cardElement.dataset.workflowstate === 'archived';
                }
                document.querySelectorAll('#modalCardDetail .group-submission-control, #detail-task-file-submit').forEach(function(control) {
                    var id = control.id || control.htmlFor || '';
                    var visible = Boolean(next);
                    if (id === 'detail-file-input') { visible = showFile; }
                    if (id === 'detail-task-file-submit') { visible = editable; }
                    if (id === 'detail-submission-file-submit' || id === 'detail-submission-url-input') {
                        visible = submitting;
                    }
                    control.classList.toggle('d-none', !visible);
                });
                var detailFileInput = document.getElementById('detail-file-input');
                if (detailFileInput) { detailFileInput.value = ''; }
                var revise = document.getElementById('detail-request-revision');
                if (revise) { revise.disabled = false; }
                document.getElementById('detail-card-duedate').textContent = duedateText || getString('noduedate');
                document.getElementById('detail-card-status').textContent =
                    cardElement.dataset.columntitle || getString('unknown');

                document.getElementById('detail-card-creator').textContent = cardElement.dataset.creator || getString('unknown');
                document.getElementById('detail-card-created').textContent = cardElement.dataset.timecreated || '';
                document.getElementById('detail-card-updated').textContent = cardElement.dataset.timemodified || '';

                // Assignment material and learner submission links are deliberately separate.
                var taskUrl = cardElement.dataset.taskurl;
                var urlContainer = document.getElementById('detail-card-url-container');
                var urlAnchor = document.getElementById('detail-card-url');
                if (taskUrl && taskUrl.trim() !== '') {
                    urlAnchor.href = taskUrl;
                    urlAnchor.textContent = taskUrl;
                    urlContainer.classList.remove('d-none');
                } else {
                    urlContainer.classList.add('d-none');
                }
                var submissionUrl = cardElement.dataset.submissionurl;
                var submissionContainer = document.getElementById('detail-submission-url-container');
                var submissionAnchor = document.getElementById('detail-submission-url');
                if (submissionUrl && submissionUrl.trim() !== '') {
                    submissionAnchor.href = submissionUrl;
                    submissionAnchor.textContent = submissionUrl;
                    submissionContainer.classList.remove('d-none');
                } else {
                    submissionContainer.classList.add('d-none');
                }
                var workflowSelect = document.getElementById('detail-workflow-state');
                if (workflowSelect) {
                    Array.from(workflowSelect.options).forEach(function(option) {
                        option.hidden = option.value !== next;
                    });
                    workflowSelect.value = next;
                    updateReviewOption(cardElement.dataset.reviewblocked === '1');
                }
                var submissionInput = document.getElementById('detail-submission-url-input');
                if (submissionInput) {
                    submissionInput.value = submissionUrl || '';
                }

                var alertEl = document.getElementById('detail-card-alert');
                if (alertClass === '') {
                    alertEl.classList.remove('d-none');
                    alertEl.textContent = alertText;
                } else {
                    alertEl.classList.add('d-none');
                }

                // Show the modal.
                detailModal.style.display = 'block';
                detailModal.classList.add('show');
                detailModal.setAttribute('aria-hidden', 'false');
                focusDialog(detailModal, cardElement.contains(document.activeElement) ? document.activeElement : cardElement, '.btn-close');
                document.body.classList.add('modal-open');

                var backdrop = document.getElementById('detail-modal-backdrop');
                if (!backdrop) {
                    backdrop = document.createElement('div');
                    backdrop.id = 'detail-modal-backdrop';
                    backdrop.className = 'modal-backdrop fade show';
                    document.body.appendChild(backdrop);
                }
            }

            function showContributionMessage(message, isError) {
                var messageEl = document.getElementById('detail-contribution-message');
                if (!messageEl) { return; }
                messageEl.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success') + ' mb-3';
                messageEl.textContent = message || getString('contribution_save_error');
            }

            function setModified(cardId, modified) {
                var card = document.querySelector('.kanban-card[data-cardid="' + cardId + '"]');
                if (card) { card.dataset.timemodifiedraw = modified; }
                if (detailModal && detailModal.dataset.cardid === String(cardId)) {
                    detailModal.dataset.modified = modified;
                    detailModal.dataset.workversion = modified;
                }
            }

            function loadContribution(cardId, changed) {
                var subtasksEl = document.getElementById('detail-subtasks');
                var contributionEl = document.getElementById('detail-contribution');
                if (!subtasksEl || !contributionEl) { return; }
                subtasksEl.innerHTML = '<div class="text-muted">' + escapeHtml(getString('loading')) + '</div>';
                contributionEl.innerHTML = '<div class="text-muted">' + escapeHtml(getString('loading')) + '</div>';
                ajax.call([{methodname: 'mod_kanban_get_card_contribution', args: {cardid: parseInt(cardId, 10), cmid: parseInt(cmid, 10)}}])[0]
                    .done(function(data) {
                        if (String(cardId) !== detailModal.dataset.cardid) { return; }
                        currentContribution = data;
                        detailModal.dataset.workversion = data.modified;
                        if (changed) { setModified(cardId, data.modified); }
                        updateReviewOption(!data.readyforreview);
                        var approved = data.subtasks.filter(function(work) { return work.status === 'accepted'; }).length;
                        var count = data.subtasks.length;
                        var progress = count ? '<strong>' + approved + '/' + count + ' ' + escapeHtml(getString('workui_approved')) + '</strong>' +
                            '<progress max="' + count + '" value="' + approved + '"></progress>' : '';
                        document.getElementById('kb-team-progress').innerHTML = progress;
                        document.getElementById('kb-review-summary').innerHTML = progress +
                            (detailModal.classList.contains('kb-reviewing') ? data.subtasks.map(function(work) {
                                return '<div class="kb-summary-line"><b>' + escapeHtml(work.assigneename) +
                                    '</b><br>' + escapeHtml(work.title) + ' · ' + escapeHtml(work.statuslabel) + '</div>';
                            }).join('') : '');
                        var assigneeselect = document.getElementById('detail-subtask-assignee');
                        var availableAssignees = data.assignees || [];
                        if (assigneeselect) {
                            assigneeselect.innerHTML = '<option value="">' +
                                escapeHtml(getString('memberwork_choose_assignee')) + '</option>' +
                                availableAssignees.map(function(m) {
                                    return '<option value="' + m.userid + '">' + escapeHtml(m.name) + '</option>';
                                }).join('');
                        }
                        var createHelp = document.getElementById('detail-subtask-help');
                        if (createHelp) {
                            createHelp.textContent = availableAssignees.length
                                ? getString('memberwork_create_help') : getString('memberwork_no_assignees');
                        }
                        var createButton = document.getElementById('detail-subtask-add');
                        if (createButton) {
                            createButton.disabled = availableAssignees.length === 0;
                        }
                        var createform = document.getElementById('detail-memberwork-create');
                        if (createform) {
                            createform.classList.toggle('d-none', !memberworkHelpers.canManageMemberWork(data));
                        }
                        subtasksEl.innerHTML = data.subtasks.length ? data.subtasks.map(function(s) {
                            var statusclass = s.status === 'accepted' ? 'bg-success' : (s.status === 'submitted' ? 'bg-primary' : (s.status === 'revision' ? 'bg-warning text-dark' : 'bg-secondary'));
                            var html = '<details id="memberwork-' + s.id + '" class="kb-work-item"' +
                                (s.cansubmit || Number(autoOpenSubtaskId) === Number(s.id) ? ' open' : '') +
                                '><summary><strong>' + escapeHtml(s.title) + '</strong>' +
                                '<span class="badge ' + statusclass + '">' + escapeHtml(s.statuslabel) + '</span><span class="small text-muted ms-auto">' + escapeHtml(getString('workui_owner')) + ': ' + escapeHtml(s.assigneename) + '</span>';
                            html += '<small>' + escapeHtml(getString('g4weight')) + ' ' + Number(s.weight) + '</small>';
                            if (s.duedate) { html += '<span class="small text-muted">' + escapeHtml(getString('workui_due')) + ': ' + escapeHtml(new Date(s.duedate * 1000).toLocaleString() + ' ' + browserZone) + '</span>'; }
                            html += '</summary><div class="kb-work-body"><div class="kb-tools">';
                            if (s.canmanage) {
                                html += '<button type="button" class="btn btn-sm btn-outline-secondary" data-edit-memberwork="' + s.id + '">' + escapeHtml(getString('workui_edit')) + '</button>' +
                                    '<button type="button" class="btn btn-sm btn-outline-danger" data-subtask-delete="' + s.id + '">' + escapeHtml(getString('workui_delete')) + '</button>';
                            }
                            html += '</div>';
                            if (s.description) { html += '<div class="mt-2">' + escapeHtml(s.description).replace(/\n/g, '<br>') + '</div>'; }
                            if (s.submittedtime) {
                                html += '<div class="small text-muted mt-2">' + escapeHtml(getString('workui_by')) + ' ' + escapeHtml(s.submittedby) + ' · ' + new Date(s.submittedtime * 1000).toLocaleString() + '</div>';
                            }
                            if (s.submissioncontent) { html += '<div class="bg-light rounded p-2 mt-2" style="white-space:pre-wrap">' + escapeHtml(s.submissioncontent) + '</div>'; }
                            if (s.submissionurl) { html += '<div class="mt-2"><a href="' + escapeHtml(s.submissionurl) + '" target="_blank" rel="noopener">' + escapeHtml(getString('workui_open')) + '</a></div>'; }
                            if (s.files.length) { html += '<ul class="small mt-2 mb-0">' + s.files.map(function(file) {
                                return '<li><a href="' + escapeHtml(file.url) + '">' + escapeHtml(file.name) + '</a>' +
                                    (file.canremove ? ' <button type="button" class="btn btn-link btn-sm text-danger p-0" data-memberwork-file-delete="' + s.id + '" data-filehash="' + escapeHtml(file.hash) + '">' + escapeHtml(getString('workui_delete')) + '</button>' : '') + '</li>';
                            }).join('') + '</ul>'; }
                            if (s.reviewcomment) { html += '<div class="alert alert-warning mt-2 mb-0"><strong>' + escapeHtml(getString('workui_feedback')) + ':</strong> ' + escapeHtml(s.reviewcomment) +
                                (s.reviewedby ? '<div class="small">' + escapeHtml(s.reviewedby) + (s.reviewedtime ? ' · ' + new Date(s.reviewedtime * 1000).toLocaleString() : '') + '</div>' : '') + '</div>'; }
                            if (s.cansubmit) {
                                html += '<div class="kb-submit"><h5><i class="fa fa-upload"></i> ' + escapeHtml(getString('workui_submit')) + '</h5><label class="form-label">' + escapeHtml(getString('workui_result')) + '</label><textarea class="form-control mb-2" rows="3" data-memberwork-content="' + s.id + '" placeholder="' + escapeHtml(getString('workui_placeholder')) + '">' + escapeHtml(s.submissioncontent) + '</textarea>' +
                                    '<label class="form-label">' + escapeHtml(getString('workui_url')) + '</label><input class="form-control mb-2" type="url" data-memberwork-url="' + s.id + '" value="' + escapeHtml(s.submissionurl) + '">' +
                                    '<label class="form-label">' + escapeHtml(getString('workui_files')) + '</label><input class="form-control mb-2" type="file" multiple data-memberwork-files="' + s.id + '">' +
                                    '<button type="button" class="btn btn-primary btn-sm" data-memberwork-submit="' + s.id + '">' + escapeHtml(getString('workui_submit')) + '</button></div>';
                            }
                            if (s.canreview) {
                                html += '<div class="border-top mt-3 pt-3"><label class="form-label">' + escapeHtml(getString('workui_comment')) + '</label><textarea class="form-control mb-2" rows="2" data-memberwork-review-comment="' + s.id + '"></textarea>';
                                if (s.status === 'submitted') {
                                    html += '<label class="d-block">' + escapeHtml(getString('g4qualityhint')) +
                                        '<input class="form-control mb-2" maxlength="500" data-quality="' + s.id + '"></label>';
                                    html += '<button type="button" class="btn btn-outline-success btn-sm me-2" data-memberwork-decision="accepted" data-subtaskid="' + s.id + '">' + escapeHtml(getString('workui_accept')) + '</button>';
                                }
                                html += '<button type="button" class="btn btn-outline-warning btn-sm" data-memberwork-decision="revision" data-subtaskid="' + s.id + '">' + escapeHtml(getString('workui_revision')) + '</button></div>';
                            }
                            html += '<div class="border-top mt-3 pt-3"><strong>' + escapeHtml(getString('workui_chat')) + '</strong>';
                            html += s.messages.length ? '<div class="small mt-2">' + s.messages.map(function(message) {
                                return '<div class="mb-2"><strong>' + escapeHtml(message.author) + '</strong> · ' + new Date(message.timecreated * 1000).toLocaleString() +
                                    '<div class="rounded bg-light p-2" style="white-space:pre-wrap">' + escapeHtml(message.message) + '</div></div>';
                            }).join('') + '</div>' : '<div class="small text-muted mt-2">' + escapeHtml(getString('workui_emptychat')) + '</div>';
                            if (s.cancomment) {
                                html += '<div class="input-group mt-2"><input type="text" class="form-control" data-memberwork-message="' + s.id + '" maxlength="2000" placeholder="' + escapeHtml(getString('workui_chatplaceholder')) + '"><button type="button" class="btn btn-outline-primary" data-memberwork-message-send="' + s.id + '">' + escapeHtml(getString('workui_send')) + '</button></div>';
                            }
                            html += '</div>';
                            return html + '</div></details>';
                        }).join('') : '<div class="text-muted">' + escapeHtml(getString('workui_empty')) + '</div>';
                        if (autoOpenSubtaskId) {
                            var targetWork = document.getElementById('memberwork-' + parseInt(autoOpenSubtaskId, 10));
                            if (targetWork) {
                                targetWork.scrollIntoView({behavior: 'smooth', block: 'center'});
                                targetWork.classList.add('border-primary');
                            }
                        }
                        if (!data.hasdata) {
                            contributionEl.innerHTML = '<div class="text-muted">' + escapeHtml(getString('workui_evidence')) + '</div>';
                        } else {
                            contributionEl.innerHTML = data.members.map(function(m) {
                                var evidence = '<div class="mb-3 border-bottom pb-2"><div class="d-flex justify-content-between"><strong>' + escapeHtml(m.name) + '</strong>' +
                                    '<span>' + escapeHtml(getString('g4cardshare')) + ' · ' +
                                    (m.share >= 0 ? m.share + '%' : escapeHtml(getString('g4empty'))) + '</span>' +
                                    (m.adjusted ? '<strong>' + m.percent.toFixed(2) + '% (' + escapeHtml(getString('workui_adjusted')) + ')</strong>' : '<span class="text-muted">' + escapeHtml(getString('workui_unadjusted')) + '</span>') + '</div>' +
                                    '<small class="text-muted">' + escapeHtml(getString('workui_work')) + ': ' + m.accepted + '/' + m.deliverables + ' ' + escapeHtml(getString('workui_accepted')) + ' · ' + m.submitted + ' ' + escapeHtml(getString('workui_submitted')) + ' · ' + m.revision + ' ' + escapeHtml(getString('workui_revise')) + ' · ' +
                                    m.events + ' ' + escapeHtml(getString('workui_events')) + '</small>' +
                                    (m.adjusted ? '<div class="small text-muted">' + escapeHtml(getString('workui_reason')) + ': ' + escapeHtml(m.adjustmentnote) +
                                        ' · ' + escapeHtml(getString('workui_adjuster')) + ': ' + escapeHtml(m.adjustedby) + (m.adjustedtime ? ' · ' + new Date(m.adjustedtime * 1000).toLocaleString() : '') + '</div>' : '') + '</div>';
                                return evidence;
                            }).join('');
                        }
                        if (data.canmanage && data.members.length) {
                            var adjust = '<div class="border rounded p-3 mt-3"><strong>' + escapeHtml(getString('workui_adjustments')) + '</strong><div class="small text-muted mb-2">' + escapeHtml(getString('workui_total')) + '</div>';
                            data.members.forEach(function(m) {
                                var value = m.adjusted ? m.percent.toFixed(2) : '';
                                adjust += '<label class="form-label small mb-1">' + escapeHtml(m.name) + ' (%)</label><input class="form-control form-control-sm mb-2" type="number" min="0" max="100" step="0.01" data-adjust-user="' + m.userid + '" value="' + value + '">';
                            });
                            adjust += '<input class="form-control form-control-sm mb-2" id="detail-adjust-note" placeholder="' + escapeHtml(getString('workui_note')) + '"><button type="button" class="btn btn-sm btn-outline-warning" id="detail-adjust-save">' + escapeHtml(getString('workui_save')) + '</button></div>';
                            contributionEl.insertAdjacentHTML('beforeend', adjust);
                        }
                        if (data.adjusthistory.length) {
                            var historyhtml = '<div class="border rounded p-3 mt-3"><strong>' + escapeHtml(getString('workui_history')) + '</strong><ul class="small mt-2 mb-0">';
                            data.adjusthistory.forEach(function(entry) {
                                historyhtml += '<li>' + escapeHtml(entry.member) + ': ' + entry.percent.toFixed(2) + '% · ' +
                                    escapeHtml(entry.setby) + ' · ' + new Date(entry.timecreated * 1000).toLocaleString() + ' · ' +
                                    escapeHtml(entry.note) + '</li>';
                            });
                            contributionEl.insertAdjacentHTML('beforeend', historyhtml + '</ul></div>');
                        }
                        if (data.activities.length) {
                            var activityhtml = '<div class="border rounded p-3 mt-3"><strong>' + escapeHtml(getString('workui_activity')) + '</strong><ul class="small mt-2 mb-0">';
                            data.activities.forEach(function(activity) {
                                activityhtml += '<li>' + escapeHtml(activity.actor) + ' · ' + escapeHtml(activity.label) +
                                    (activity.details ? ' · ' + escapeHtml(activity.details) : '') + ' · ' +
                                    new Date(activity.timecreated * 1000).toLocaleString() + '</li>';
                            });
                            contributionEl.insertAdjacentHTML('beforeend', activityhtml + '</ul></div>');
                        }
                    }).fail(function(error) {
                        var errorcode = error && (error.errorcode || error.exception || error.error);
                        var detail = errorcode ? ' ' + getString('workui_code') + ': ' + errorcode + '.' : '';
                        if (error) { console.error('Kanban member-work request failed', error); }
                        subtasksEl.innerHTML = '<div class="text-danger">' + escapeHtml(getString('workui_workerror')) + escapeHtml(detail) + ' ' + escapeHtml(getString('workui_cache')) + '</div>';
                        contributionEl.innerHTML = '<div class="text-danger">' + escapeHtml(getString('workui_dataerror')) + escapeHtml(detail) + '</div>';
                    });
            }

            /**
             * Escapes text before inserting it into HTML.
             *
             * @param {string} value Text to escape.
             * @returns {string} Escaped HTML.
             */
            function escapeHtml(value) {
                var div = document.createElement('div');
                div.textContent = value || '';
                return div.innerHTML;
            }

            /**
             * Closes the card detail modal.
             */
            function closeDetailModal() {
                if (!detailModal) {
                    return;
                }
                detailModal.style.display = 'none';
                restoreFocus(detailModal);
                detailModal.classList.remove('show');
                detailModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('modal-open');
                var backdrop = document.getElementById('detail-modal-backdrop');
                if (backdrop) {
                    backdrop.remove();
                }
            }

            // ==========================================
            // 2b. EDIT CARD (including assignees)
            // ==========================================
            var editModal = null;
            var editErrorAlert = null;

            /**
             * Converts a unix timestamp to datetime-local input value.
             *
             * @param {number} timestamp Unix timestamp in seconds.
             * @returns {string} Value suitable for datetime-local input.
             */
            function timestampToDatetimeLocal(timestamp) {
                if (!timestamp) {
                    return '';
                }
                var d = new Date(timestamp * 1000);
                var pad = function(n) {
                    return (n < 10 ? '0' : '') + n;
                };
                return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
                    'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
            }

            /**
             * Opens the edit modal and prefills card data.
             *
             * @param {HTMLElement} cardElement Card element.
             */
            function openEditModal(cardElement) {
                if (isDragging) {
                    return;
                }
                editModal = document.getElementById('modalEditCard');
                if (!editModal) {
                    return;
                }
                editErrorAlert = document.getElementById('edit-card-error-alert');
                var cardId = cardElement.dataset.cardid;
                editModal.dataset.modified = cardElement.dataset.timemodifiedraw;
                document.getElementById('edit-card-priority').value = cardElement.dataset.priority || 'medium';
                document.getElementById('edit-card-id').value = cardId;
                document.getElementById('edit-card-title-input').value = cardElement.dataset.title || '';
                var rawDesc = cardElement.querySelector('.card-desc-raw');
                document.getElementById('edit-card-desc-input').value = rawDesc ? rawDesc.textContent.trim() : '';
                document.getElementById('edit-card-duedate-input').value =
                    timestampToDatetimeLocal(parseInt(cardElement.dataset.duedate || '0', 10));
                document.getElementById('edit-card-url-input').value = cardElement.dataset.taskurl || '';
                var selectedIds = (cardElement.dataset.assigneeids || '').split(',').map(function(s) {
                    return s.trim();
                }).filter(function(s) {
                    return s !== '';
                });
                resetEditPicker(selectedIds);
                if (editErrorAlert) {
                    editErrorAlert.classList.add('d-none');
                    editErrorAlert.innerText = '';
                }
                editModal.style.display = 'block';
                editModal.classList.add('show');
                editModal.setAttribute('aria-hidden', 'false');
                focusDialog(editModal, cardElement.querySelector('.btn-edit-card') || cardElement, '#edit-card-title-input');
                document.body.classList.add('modal-open');
                var backdrop = document.getElementById('edit-modal-backdrop');
                if (!backdrop) {
                    backdrop = document.createElement('div');
                    backdrop.id = 'edit-modal-backdrop';
                    backdrop.className = 'modal-backdrop fade show';
                    document.body.appendChild(backdrop);
                }
            }

            /**
             * Closes the edit modal.
             */
            function closeEditModal() {
                if (!editModal) {
                    editModal = document.getElementById('modalEditCard');
                }
                if (!editModal) {
                    return;
                }
                editModal.style.display = 'none';
                restoreFocus(editModal);
                editModal.setAttribute('aria-hidden', 'true');
                editModal.classList.remove('show');
                document.body.classList.remove('modal-open');
                var backdrop = document.getElementById('edit-modal-backdrop');
                if (backdrop) {
                    backdrop.remove();
                }
            }

            document.addEventListener('click', function(e) {
                var editButton = e.target.closest && e.target.closest('.btn-edit-card');
                if (editButton) {
                    e.preventDefault();
                    e.stopPropagation();
                    var editCard = editButton.closest('.kanban-card');
                    if (editCard) {
                        openEditModal(editCard);
                    }
                    return;
                }
                var dismissEdit = e.target.closest && e.target.closest(
                    '#modalEditCard [data-bs-dismiss="modal"], #modalEditCard .btn-close, ' +
                    '#modalEditCard .btn-secondary'
                );
                if (dismissEdit) {
                    closeEditModal();
                    return;
                }
                if (editModal && editModal.style.display === 'block' && e.target.id === 'edit-modal-backdrop') {
                    closeEditModal();
                }
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Tab') {
                    var dialog = [modal, editModal, detailModal, groupMembersModal, finalSubmissionModal, columnModal]
                        .find(function(item) { return item && item.classList.contains('show') && item.contains(e.target); });
                    if (dialog) {
                        wrapTab(e, dialog);
                    }
                }
                if (e.key === 'Escape') {
                    if (editModal && editModal.classList.contains('show')) {
                        closeEditModal();
                    } else if (activeToggle) {
                        closeColumnActions(true);
                    } else if (detailModal && detailModal.classList.contains('show')) {
                        closeDetailModal();
                    } else if (finalSubmissionModal && finalSubmissionModal.classList.contains('show')) {
                        closeFinalSubmissionModal();
                    } else if (groupMembersModal && groupMembersModal.classList.contains('show')) {
                        closeGroupMembersModal();
                    } else if (columnModal && columnModal.classList.contains('show')) {
                        closeColumnModal();
                    } else if (modal && modal.classList.contains('show')) {
                        closeModal();
                    }
                }
            });

            document.addEventListener('click', function(e) {
                if (e.target.closest && e.target.closest('#btn-update-card')) {
                    var cardIdVal = document.getElementById('edit-card-id').value;
                    var newTitle = document.getElementById('edit-card-title-input').value.trim();
                    var newDesc = document.getElementById('edit-card-desc-input').value.trim();
                    var newDuedateStr = document.getElementById('edit-card-duedate-input').value;
                    var newUrl = document.getElementById('edit-card-url-input').value.trim();
                    var newAssigneeBox = document.getElementById('edit-card-assignee-input');
                    var newAssigneeIds = [];
                    if (newAssigneeBox) {
                        var checkedBoxes = newAssigneeBox.querySelectorAll('input[type="checkbox"]:checked');
                        newAssigneeIds = Array.from(checkedBoxes).map(function(box) {
                            return parseInt(box.value, 10);
                        }).filter(function(value) {
                            return !isNaN(value);
                        });
                    }
                    editErrorAlert = document.getElementById('edit-card-error-alert');
                    if (!newTitle) {
                        editErrorAlert.innerText = getString('required');
                        editErrorAlert.classList.remove('d-none');
                        return;
                    }
                    var newDuedateTimestamp = 0;
                    if (newDuedateStr) {
                        var selectedDate = new Date(newDuedateStr);
                        var now = new Date();
                        if (selectedDate.getTime() < (now.getTime() - 60000)) {
                            editErrorAlert.innerText = getString('error_duedate_past');
                            editErrorAlert.classList.remove('d-none');
                            return;
                        }
                        newDuedateTimestamp = Math.floor(selectedDate.getTime() / 1000);
                    }
                    ajax.call([{
                        methodname: 'mod_kanban_update_card',
                        args: {
                            cardid: parseInt(cardIdVal),
                            expectedmodified: Number(editModal.dataset.modified),
                            cmid: parseInt(cmid),
                            title: newTitle,
                            priority: document.getElementById('edit-card-priority').value,
                            description: newDesc,
                            duedate: newDuedateTimestamp,
                            submissionurl: newUrl,
                            assignees: newAssigneeIds
                        }
                    }])[0].done(function(response) {
                        if (response.status) {
                            closeEditModal();
                            window.location.reload();
                        }
                    }).fail(function(error) {
                        var message = (error && error.message) ? error.message : getString('errorgeneric');
                        editErrorAlert.innerText = message;
                        editErrorAlert.classList.remove('d-none');
                    });
                }
            });

            // Open the detail modal when a card is clicked.
            document.addEventListener('click', function(e) {
                if (isDragging) {
                    return;
                }

                if (e.target.closest && (e.target.closest('.btn-edit-card') || e.target.closest('#modalEditCard'))) {
                    return;
                }

                var viewButton = e.target.closest && e.target.closest('.btn-view-card');
                if (viewButton) {
                    e.preventDefault();
                    e.stopPropagation();
                    var viewCard = viewButton.closest('.kanban-card');
                    if (viewCard) {
                        openDetailModal(viewCard);
                    }
                    return;
                }

                var card = e.target.closest && e.target.closest('.kanban-card');
                if (card && !e.target.closest('.btn-delete-card') && !e.target.closest('.btn-edit-card') &&
                    !e.target.closest('.btn-view-card') && !e.target.closest('.badge')) {
                    openDetailModal(card);
                    return;
                }
            });

            document.addEventListener('click', function(e) {
                var submit = e.target.closest && e.target.closest('#detail-card-comment-submit');
                if (!submit) {
                    return;
                }
                var input = document.getElementById('detail-card-comment-input');
                var cardId = detailModal.dataset.cardid;
                var card = document.querySelector('.kanban-card[data-cardid="' + cardId + '"]');
                if (!input.value.trim() || !cardId) {
                    return;
                }
                ajax.call([{
                    methodname: 'mod_kanban_add_comment',
                    args: {cardid: parseInt(cardId), cmid: parseInt(cmid), comment: input.value.trim()}
                }])[0].done(function() {
                    input.value = '';
                    if (card) {
                        openDetailModal(card, 'feedback');
                    }
                }).fail(notification.exception);
            });

            document.addEventListener('click', function(e) {
                var progressButton = e.target.closest && e.target.closest('#detail-progress-submit');
                if (progressButton) {
                    var progressCardId = parseInt(detailModal.dataset.cardid, 10);
                    progressButton.disabled = true;
                    ajax.call([{
                        methodname: 'mod_kanban_update_progress',
                        args: {
                            cardid: progressCardId,
                            expectedmodified: Number(detailModal.dataset.modified),
                            cmid: parseInt(cmid, 10),
                            workflowstate: document.getElementById('detail-workflow-state').value,
                            submissionurl: document.getElementById('detail-submission-url-input').value.trim()
                        }
                    }])[0].done(function() {
                        window.location.reload();
                    }).fail(function(error) {
                        document.getElementById('detail-action-message').textContent =
                            (error && error.message) ? error.message : getString('errorgeneric');
                        progressButton.disabled = false;
                    });
                    return;
                }

                var approveButton = e.target.closest && e.target.closest('#detail-approve');
                if (approveButton) {
                    approveButton.disabled = true;
                    ajax.call([{
                        methodname: 'mod_kanban_transition_card',
                        args: {
                            cardid: parseInt(detailModal.dataset.cardid, 10),
                            cmid: parseInt(cmid, 10),
                            to: 'completed',
                            comment: (document.getElementById('kb-review-note')?.value || '').trim(),
                            expectedmodified: Number(detailModal.dataset.modified || 0)
                        }
                    }])[0].done(function() {
                        if (!document.querySelector('.kanban-board-container[data-canmanage="1"]')) {
                            window.location.reload();
                            return;
                        }
                        window.location.href = M.cfg.wwwroot + '/mod/kanban/dashboard.php?id=' +
                            parseInt(cmid, 10) + '&group=' + parseInt(currentGroupId || 0, 10);
                    }).fail(function(error) {
                        document.getElementById('detail-action-message').textContent =
                            (error && error.message) ? error.message : getString('errorgeneric');
                        approveButton.disabled = false;
                    });
                    return;
                }

                var revisionButton = e.target.closest && e.target.closest('#detail-request-revision');
                if (revisionButton) {
                    var feedbackInput = document.getElementById('kb-review-note');
                    var feedback = feedbackInput ? feedbackInput.value.trim() : '';
                    if (!feedback) {
                        document.getElementById('detail-action-message').textContent =
                            getString('revisioncommentrequired');
                        return;
                    }
                    revisionButton.disabled = true;
                    ajax.call([{
                        methodname: 'mod_kanban_request_revision',
                        args: {
                            cardid: parseInt(detailModal.dataset.cardid, 10),
                            cmid: parseInt(cmid, 10),
                            comment: feedback,
                            expectedmodified: Number(detailModal.dataset.modified || 0)
                        }
                    }])[0].done(function() {
                        window.location.reload();
                    }).fail(function(error) {
                        document.getElementById('detail-action-message').textContent =
                            (error && error.message) ? error.message : getString('errorgeneric');
                        revisionButton.disabled = false;
                    });
                    return;
                }

                var uploadButton = e.target.closest && e.target.closest(
                    '#detail-submission-file-submit, #detail-task-file-submit'
                );
                if (uploadButton) {
                    var fileInput = document.getElementById('detail-file-input');
                    var message = document.getElementById('detail-action-message');
                    if (!fileInput.files.length) {
                        message.textContent = getString('error_upload_empty');
                        return;
                    }
                    var uploadData = new FormData();
                    uploadData.append('cmid', cmid);
                    uploadData.append('cardid', detailModal.dataset.cardid);
                    uploadData.append('expectedmodified', detailModal.dataset.modified);
                    uploadData.append('kind', uploadButton.id === 'detail-task-file-submit' ? 'task' : 'submission');
                    uploadData.append('sesskey', M.cfg.sesskey);
                    Array.from(fileInput.files).forEach(function(file) {
                        uploadData.append('attachments[]', file);
                    });
                    uploadButton.disabled = true;
                    fetch(M.cfg.wwwroot + '/mod/kanban/upload_card_file.php', {
                        method: 'POST', body: uploadData, credentials: 'same-origin'
                    }).then(function(response) {
                        return response.json().then(function(data) {
                            if (!response.ok || !data.status) {
                                throw new Error(data.message || getString('errorgeneric'));
                            }
                            return data;
                        });
                    }).then(function(data) {
                        var uploadedId = uploadData.get('cardid');
                        setModified(uploadedId, data.modified);
                        if (detailModal.dataset.cardid !== uploadedId) { return; }
                        var detailCard = document.querySelector('.kanban-card[data-cardid="' +
                            detailModal.dataset.cardid + '"]');
                        fileInput.value = '';
                        openDetailModal(detailCard);
                    }).catch(function(error) {
                        message.textContent = error.message || getString('errorgeneric');
                    }).finally(function() {
                        uploadButton.disabled = false;
                    });
                    return;
                }

                var coverButton = e.target.closest && e.target.closest('.kb-change-cover');
                if (coverButton) {
                    var coverCardId = detailModal.dataset.cardid;
                    coverButton.disabled = true;
                    ajax.call([{
                        methodname: 'mod_kanban_set_card_cover',
                        args: {cardid: Number(coverCardId), cmid: Number(cmid),
                            expectedmodified: Number(detailModal.dataset.modified),
                            filehash: coverButton.dataset.filehash, remove: coverButton.dataset.remove === '1'}
                    }])[0].done(function() {
                        window.location.reload();
                    }).fail(function(error) {
                        coverButton.disabled = false;
                        notification.exception(error);
                    });
                    return;
                }
                var deleteFileBtn = e.target.closest && e.target.closest('.delete-card-file');
                if (!deleteFileBtn) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                var fileHash = deleteFileBtn.dataset.filehash;
                var cardId = deleteFileBtn.dataset.cardid;
                if (!fileHash || !cardId) {
                    return;
                }
                if (!confirm(getString('confirmdeletefile'))) {
                    return;
                }
                ajax.call([{
                    methodname: 'mod_kanban_delete_card_file',
                    args: {cardid: parseInt(cardId), cmid: parseInt(cmid), filehash: fileHash,
                        expectedmodified: Number(detailModal.dataset.modified)}
                }])[0].done(function(data) {
                    setModified(cardId, data.modified);
                    if (String(cardId) !== detailModal.dataset.cardid) { return; }
                    var card = document.querySelector('.kanban-card[data-cardid="' + cardId + '"]');
                    if (card) {
                        openDetailModal(card);
                    }
                }).fail(notification.exception);
            });

            // Close the detail modal.
            document.addEventListener('click', function(e) {
                if (isDragging) {
                    return;
                }
                var closeBtn = e.target.closest && e.target.closest('#modalCardDetail .btn-close, #modalCardDetail .btn-secondary');
                if (closeBtn) {
                    closeDetailModal();
                    return;
                }
            });

            // Close the modal when the backdrop is clicked.
            document.addEventListener('click', function(e) {
                if (detailModal && detailModal.style.display === 'block' && e.target.id === 'detail-modal-backdrop') {
                    closeDetailModal();
                }
            });

            // Use event delegation so handlers work even if elements are added later
            document.addEventListener('click', function(e) {
                var tab = e.target.closest && e.target.closest('[data-contrib-tab]');
                if (tab) {
                    selectPane(tab.dataset.contribTab);
                    return;
                }
                var editMemberWork = e.target.closest && e.target.closest('[data-edit-memberwork]');
                if (editMemberWork && currentContribution) {
                    var editId = parseInt(editMemberWork.dataset.editMemberwork, 10);
                    var editItem = currentContribution.subtasks.find(function(item) { return item.id === editId; });
                    if (editItem) {
                        var editButton = document.getElementById('detail-subtask-add');
                        if (!editButton) { return; }
                        document.getElementById('detail-subtask-title').value = editItem.title;
                        document.getElementById('detail-subtask-description').value = editItem.description;
                        document.getElementById('detail-subtask-assignee').value = editItem.assigneeid;
                        document.getElementById('detail-subtask-duedate').value = editItem.duedate
                            ? timestampToDatetimeLocal(editItem.duedate) : '';
                        var weights = document.getElementById('detail-subtask-weight');
                        weights.value = String(editItem.weight);
                        if (!weights.value) { weights.add(new Option(editItem.weight, editItem.weight, false, true)); }
                        editButton.dataset.editSubtaskid = editId;
                        editButton.textContent = editButton.dataset.save;
                        document.getElementById('detail-memberwork-create').open = true;
                        document.getElementById('detail-memberwork-create').scrollIntoView({behavior: 'smooth', block: 'center'});
                    }
                    return;
                }
                if (e.target.matches('#detail-subtask-add')) {
                    var title = document.getElementById('detail-subtask-title').value.trim();
                    var assignee = parseInt(document.getElementById('detail-subtask-assignee').value, 10) || 0;
                    var description = document.getElementById('detail-subtask-description').value.trim();
                    var dateField = document.getElementById('detail-subtask-duedate');
                    if (!dateField.reportValidity()) { return; }
                    var duevalue = dateField.value;
                    var duedate = duevalue ? Math.floor(new Date(duevalue).getTime() / 1000) : 0;
                    var saveButton = document.getElementById('detail-subtask-add');
                    var editSubtaskId = parseInt(saveButton.dataset.editSubtaskid, 10) || 0;
                    if (!title || !assignee) { showContributionMessage(getString('workui_required'), true); return; }
                    saveButton.disabled = true;
                    ajax.call([{methodname: 'mod_kanban_save_subtask', args: {
                        cardid: parseInt(detailModal.dataset.cardid, 10), cmid: parseInt(cmid, 10), subtaskid: editSubtaskId,
                        expectedmodified: Number(detailModal.dataset.workversion),
                        weight: Number(document.getElementById('detail-subtask-weight').value || 1),
                        title: title, assigneeid: assignee, description: description, duedate: duedate
                    }}])[0]
                        .done(function() {
                            document.getElementById('detail-subtask-title').value = '';
                            document.getElementById('detail-subtask-description').value = '';
                            document.getElementById('detail-subtask-duedate').value = '';
                            document.getElementById('detail-subtask-weight').value = '1';
                            delete saveButton.dataset.editSubtaskid;
                            saveButton.textContent = saveButton.dataset.create;
                            showContributionMessage(getString(editSubtaskId ? 'memberwork_updated' : 'subtask_saved'), false);
                            loadContribution(detailModal.dataset.cardid, true);
                        })
                        .fail(function(error) { showContributionMessage(error && error.message, true); })
                        .always(function() { saveButton.disabled = false; });
                    return;
                }
                var submitMemberWork = e.target.closest && e.target.closest('[data-memberwork-submit]');
                if (submitMemberWork) {
                    var submitId = parseInt(submitMemberWork.dataset.memberworkSubmit, 10);
                    var resultContent = document.querySelector('[data-memberwork-content="' + submitId + '"]').value.trim();
                    var resultUrl = document.querySelector('[data-memberwork-url="' + submitId + '"]').value.trim();
                    var resultFiles = document.querySelector('[data-memberwork-files="' + submitId + '"]').files;
                    submitMemberWork.disabled = true;
                    var workCardId = detailModal.dataset.cardid;
                    var workVersion = Number(detailModal.dataset.workversion);
                    var uploadPromise = Promise.resolve();
                    if (resultFiles.length) {
                        var memberWorkForm = new FormData();
                        memberWorkForm.append('cmid', cmid);
                        memberWorkForm.append('subtaskid', submitId);
                        memberWorkForm.append('expectedmodified', detailModal.dataset.workversion);
                        memberWorkForm.append('sesskey', M.cfg.sesskey);
                        Array.from(resultFiles).forEach(function(file) { memberWorkForm.append('attachments[]', file); });
                        uploadPromise = fetch(M.cfg.wwwroot + '/mod/kanban/upload_member_work_file.php', {
                            method: 'POST', body: memberWorkForm, credentials: 'same-origin'
                        }).then(function(response) {
                            return response.json().then(function(data) {
                                if (!response.ok || !data.status) { throw new Error(data.message || getString('errorgeneric')); }
                                workVersion = data.modified;
                                setModified(workCardId, workVersion);
                            });
                        });
                    }
                    uploadPromise.then(function() {
                        return ajax.call([{methodname: 'mod_kanban_submit_member_work', args: {
                            expectedmodified: workVersion, subtaskid: submitId, cmid: parseInt(cmid, 10), content: resultContent, url: resultUrl
                        }}])[0];
                    }).then(function() {
                        showContributionMessage(getString('workui_done'), false);
                        loadContribution(detailModal.dataset.cardid, true);
                    }).catch(function(error) {
                        showContributionMessage(error && error.message, true);
                    }).finally(function() { submitMemberWork.disabled = false; });
                    return;
                }
                var reviewWork = e.target.closest && e.target.closest('[data-memberwork-decision]');
                if (reviewWork) {
                    var reviewId = parseInt(reviewWork.dataset.subtaskid, 10);
                    var reviewNote = document.querySelector('[data-memberwork-review-comment="' + reviewId + '"]').value.trim();
                    if (reviewWork.dataset.memberworkDecision === 'revision' && !reviewNote) {
                        showContributionMessage(getString('workui_explain'), true);
                        return;
                    }
                    reviewWork.disabled = true;
                    ajax.call([{methodname: 'mod_kanban_review_member_work', args: {
                        quality: reviewWork.dataset.memberworkDecision === 'accepted' ?
                            document.querySelector('[data-quality="' + reviewId + '"]').value.trim() : '',
                        expectedmodified: Number(detailModal.dataset.workversion), subtaskid: reviewId, cmid: parseInt(cmid, 10), decision: reviewWork.dataset.memberworkDecision, comment: reviewNote
                    }}])[0].done(function() {
                        showContributionMessage(reviewWork.dataset.memberworkDecision === 'accepted' ? getString('workui_acceptedmsg') : getString('workui_returned'), false);
                        loadContribution(detailModal.dataset.cardid, true);
                    }).fail(function(error) {
                        showContributionMessage(error && error.message, true);
                    }).always(function() { reviewWork.disabled = false; });
                    return;
                }
                var sendWorkMessage = e.target.closest && e.target.closest('[data-memberwork-message-send]');
                if (sendWorkMessage) {
                    var messageWorkId = parseInt(sendWorkMessage.dataset.memberworkMessageSend, 10);
                    var messageInput = document.querySelector('[data-memberwork-message="' + messageWorkId + '"]');
                    var messageText = messageInput ? messageInput.value.trim() : '';
                    if (!messageText) { showContributionMessage(getString('workui_write'), true); return; }
                    sendWorkMessage.disabled = true;
                    ajax.call([{methodname: 'mod_kanban_send_member_work_message', args: {
                        subtaskid: messageWorkId, cmid: parseInt(cmid, 10), message: messageText
                    }}])[0].done(function() {
                        showContributionMessage(getString('workui_sent'), false);
                        loadContribution(detailModal.dataset.cardid, true);
                    }).fail(function(error) {
                        showContributionMessage(error && error.message, true);
                    }).always(function() { sendWorkMessage.disabled = false; });
                    return;
                }
                var deleteWorkFile = e.target.closest && e.target.closest('[data-memberwork-file-delete]');
                if (deleteWorkFile) {
                    deleteWorkFile.disabled = true;
                    ajax.call([{methodname: 'mod_kanban_delete_member_work_file', args: {
                        subtaskid: parseInt(deleteWorkFile.dataset.memberworkFileDelete, 10),
                        expectedmodified: Number(detailModal.dataset.workversion),
                        cmid: parseInt(cmid, 10), filehash: deleteWorkFile.dataset.filehash
                    }}])[0].done(function() {
                        showContributionMessage(getString('workui_removed'), false);
                        loadContribution(detailModal.dataset.cardid, true);
                    }).fail(function(error) {
                        showContributionMessage(error && error.message, true);
                    }).always(function() { deleteWorkFile.disabled = false; });
                    return;
                }
                if (e.target.matches('#detail-adjust-save')) {
                    var adjustments = Array.from(document.querySelectorAll('[data-adjust-user]')).map(function(input) {
                        return {userid: parseInt(input.dataset.adjustUser, 10), percent: parseFloat(input.value) || 0};
                    });
                    var note = document.getElementById('detail-adjust-note').value.trim();
                    var total = adjustments.reduce(function(sum, item) { return sum + item.percent; }, 0);
                    if (!note || Math.abs(total - 100) > 0.01) { showContributionMessage(getString('workui_invalid'), true); return; }
                    ajax.call([{methodname: 'mod_kanban_set_contribution_adjust', args: {cardid: parseInt(detailModal.dataset.cardid, 10), cmid: parseInt(cmid, 10), adjustments: adjustments, note: note}}])[0]
                        .done(function() {
                            showContributionMessage(getString('contribution_adjustment_saved'), false);
                            loadContribution(detailModal.dataset.cardid, true);
                        })
                        .fail(function(error) { showContributionMessage(error && error.message, true); });
                    return;
                }
                var deleteSubtask = e.target.closest && e.target.closest('[data-subtask-delete]');
                if (deleteSubtask) {
                    ajax.call([{methodname: 'mod_kanban_delete_subtask', args: {expectedmodified: Number(detailModal.dataset.workversion), subtaskid: parseInt(deleteSubtask.dataset.subtaskDelete, 10), cmid: parseInt(cmid, 10)}}])[0]
                        .done(function() {
                            showContributionMessage(getString('subtask_deleted'), false);
                            loadContribution(detailModal.dataset.cardid, true);
                        })
                        .fail(function(error) { showContributionMessage(error && error.message, true); });
                    return;
                }
                var btn = e.target.closest && e.target.closest('.btn-open-modal, [data-setup-assign]');
                if (btn) {
                    e.preventDefault();
                    var colId = btn.dataset.columnid;
                    createTrigger = btn;
                    openModal(colId);
                    return;
                }

                var dismissAdd = e.target.closest && e.target.closest(
                    '#modalAddCard [data-bs-dismiss="modal"], #modalAddCard .btn-close, ' +
                    '#modalAddCard .modal .btn-secondary'
                );
                if (dismissAdd) {
                    closeModal();
                    return;
                }

            });

            document.addEventListener('change', function(e) {
                var checkbox = e.target.closest && e.target.closest('[data-subtask-toggle]');
                if (!checkbox) { return; }
                checkbox.disabled = true;
                ajax.call([{methodname: 'mod_kanban_toggle_subtask', args: {subtaskid: parseInt(checkbox.dataset.subtaskToggle, 10), cmid: parseInt(cmid, 10)}}])[0]
                    .done(function() {
                        showContributionMessage(getString('subtask_updated'), false);
                        loadContribution(detailModal.dataset.cardid, true);
                    })
                    .fail(function(error) {
                        checkbox.checked = !checkbox.checked;
                        checkbox.disabled = false;
                        showContributionMessage(error && error.message, true);
                    });
            });

            // ==========================================
            // 3. CREATE CARD & DATE VALIDATION
            // ==========================================
            var btnSubmit = document.getElementById('btn-submit-card');
            if (btnSubmit) {
                btnSubmit.addEventListener('click', function() {
                    if (btnSubmit.disabled) { return; }
                    var columnId = document.getElementById('card-column-id').value;
                    var title = document.getElementById('card-title-input').value.trim();
                    var desc = document.getElementById('card-desc-input').value.trim();
                    var duedateStr = document.getElementById('card-duedate-input').value;
                    var assigneeBox = document.getElementById('card-assignee-input');
                    var assigneeIds = [];
                    if (assigneeBox) {
                        var createChecked = assigneeBox.querySelectorAll('input[type="checkbox"]:checked');
                        assigneeIds = Array.from(createChecked).map(function(box) {
                            return parseInt(box.value, 10);
                        }).filter(function(value) {
                            return !isNaN(value);
                        });
                    }

                    // Validate the task name.
                    if (!title) {
                        errorAlert.innerText = getString('required');
                        errorAlert.classList.remove('d-none');
                        return;
                    }

                    // Validate the due date.
                    var duedateTimestamp = 0;
                    if (duedateStr) {
                        var selectedDate = new Date(duedateStr);
                        var now = new Date();

                        // Reject a date in the past.
                        if (selectedDate.getTime() < (now.getTime() - 60000)) {
                            errorAlert.innerText = getString('error_duedate_past');
                            errorAlert.classList.remove('d-none');
                            return;
                        }

                        duedateTimestamp = Math.floor(selectedDate.getTime() / 1000);
                    }

                    var chosen = targets ? selectedTargets() : [];
                    if (targets && (!chosen.length || (mode.value === 'whole' && chosen[0].dataset.leader === '0'))) {
                        errorAlert.innerText = getString(chosen.length ? 'assignneedleader' : 'assignmentgrouprequired');
                        errorAlert.classList.remove('d-none');
                        return;
                    }
                    if (!duedateStr || ((!targets || mode.value === 'people') && !assigneeIds.length)) {
                        errorAlert.innerText = getString('error_assignment_fields_required');
                        errorAlert.classList.remove('d-none');
                        return;
                    }
                    var taskUrl = document.getElementById('card-url-input').value.trim();
                    var formData = new FormData();
                    formData.append('kanbanid', kanbanid);
                    formData.append('columnid', columnId);
                    if (targets) {
                        formData.append('assignmentmode', mode.value);
                        formData.append('requestid', requestId);
                        formData.append('targetcount', chosen.length);
                        chosen.forEach(function(option) {
                            formData.append('targets[' + option.value + ']', option.dataset.version);
                        });
                        if (mode.value !== 'people') { assigneeIds = []; }
                    } else {
                        formData.append('group', currentGroupId || 0);
                    }
                    formData.append('cmid', cmid);
                    formData.append('title', title);
                    formData.append('description', desc);
                    formData.append('duedate', duedateTimestamp);
                    formData.append('taskurl', taskUrl);
                    formData.append('sesskey', M.cfg.sesskey);
                    assigneeIds.forEach(function(assigneeId) {
                        formData.append('assignees[]', assigneeId);
                    });
                    if (attachmentsInput && attachmentsInput.files && attachmentsInput.files.length) {
                        Array.from(attachmentsInput.files).forEach(function(file) {
                            formData.append('attachments[]', file);
                        });
                    }

                    var submitButton = document.getElementById('btn-submit-card');
                    submitButton.disabled = true;
                    submitButton.setAttribute('aria-busy', 'true');
                    fetch(M.cfg.wwwroot + '/mod/kanban/upload_and_create_card.php', {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    }).then(function(response) {
                        return response.text().then(function(text) {
                            var data;
                            try {
                                data = JSON.parse(text);
                            } catch (parseError) {
                                throw new Error(getString('errornotjson', {
                                    status: response.status,
                                    body: (text || '').substring(0, 300)
                                }));
                            }
                            if (!response.ok || !data.status) {
                                throw new Error(data.message || getString('errorhttpcode', response.status));
                            }
                            return data;
                        });
                    }).then(function() {
                        closeModal();
                        window.location.reload();
                    }).catch(function(error) {
                        errorAlert.innerText = error instanceof TypeError ? getString('retryconnection') :
                            error.message || getString('errorgeneric');
                        errorAlert.classList.remove('d-none');
                        if (modal.classList.contains('show')) {
                            errorAlert.focus();
                        }
                    }).finally(function() {
                        submitButton.disabled = false;
                        submitButton.removeAttribute('aria-busy');
                    });
                });
            }

            /**
             * Calls a column management external function.
             *
             * @param {string} methodname External function name.
             * @param {Object} args External function arguments.
             * @returns {Promise} Moodle AJAX request.
             */
            function columnRequest(methodname, args) {
                args.cmid = parseInt(cmid);
                return ajax.call([{methodname: methodname, args: args}])[0];
            }

            /**
             * Gets column IDs in their current visual order.
             *
             * @returns {number[]} Column identifiers.
             */
            function getColumnIds() {
                return Array.from(document.querySelectorAll('.kanban-column')).map(function(column) {
                    return parseInt(column.dataset.columnid, 10);
                });
            }

            var columnModal = document.getElementById('modalColumn');
            var columnTrigger;
            var activeToggle;

            function closeColumnActions(restoreFocus) {
                if (!activeToggle) {
                    return;
                }
                var trigger = activeToggle;
                activeToggle = null;
                document.getElementById(trigger.getAttribute('aria-controls')).hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
                if (restoreFocus) {
                    trigger.focus();
                }
            }

            document.addEventListener('focusin', function(e) {
                if (activeToggle && !activeToggle.closest('.kanban-column').contains(e.target)) {
                    closeColumnActions(false);
                }
            });

            function closeColumnModal() {
                if (!columnModal) {
                    return;
                }
                columnModal.classList.remove('show');
                columnModal.style.display = 'none';
                columnModal.setAttribute('aria-hidden', 'true');
                if (columnTrigger) {
                    columnTrigger.focus();
                }
                document.body.classList.remove('modal-open');
            }

            function openColumnModal(data) {
                if (!columnModal) {
                    return;
                }
                document.getElementById('column-id-input').value = data.columnid || '';
                document.getElementById('column-title-input').value = data.title || '';
                document.getElementById('column-description-input').value = data.description || '';
                document.getElementById('column-color-input').value = data.color || '#eef4f8';
                document.getElementById('column-wip-input').value = data.wip || '0';
                document.getElementById('column-error-alert').classList.add('d-none');
                columnModal.style.display = 'block';
                columnModal.classList.add('show');
                columnModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('modal-open');
                document.getElementById('column-title-input').focus();
            }

            document.addEventListener('click', function(e) {
                var toggle = e.target.closest && e.target.closest('.kb-column-toggle');
                var previous = activeToggle;
                closeColumnActions(false);
                if (toggle) {
                    if (toggle !== previous) {
                        activeToggle = toggle;
                        var actions = document.getElementById(toggle.getAttribute('aria-controls'));
                        var order = getColumnIds();
                        var position = order.indexOf(Number(toggle.closest('.kanban-column').dataset.columnid));
                        actions.querySelector('[data-direction="-1"]').disabled = position <= 0;
                        actions.querySelector('[data-direction="1"]').disabled = position === order.length - 1;
                        actions.hidden = false;
                        toggle.setAttribute('aria-expanded', 'true');
                    }
                    return;
                }
                var addButton = e.target.closest && e.target.closest('.btn-add-column');
                var editButton = e.target.closest && e.target.closest('.btn-edit-column');
                var deleteButton = e.target.closest && e.target.closest('.btn-delete-column');
                var moveButton = e.target.closest && e.target.closest('.btn-move-column');

                if (addButton || editButton) {
                    columnTrigger = addButton || previous;
                    openColumnModal(editButton ? editButton.dataset : {});
                    return;
                }

                if (previous && (deleteButton || moveButton)) {
                    previous.focus();
                }
                if (deleteButton) {
                    if (!confirm(getString('confirmdeletecolumn', deleteButton.dataset.title))) {
                        return;
                    }
                    columnRequest('mod_kanban_delete_column', {
                        columnid: parseInt(deleteButton.dataset.columnid)
                    }).done(function() {
                        window.location.reload();
                    }).fail(notification.exception);
                    return;
                }

                if (moveButton) {
                    var ids = getColumnIds();
                    var columnId = parseInt(moveButton.dataset.columnid);
                    var index = ids.indexOf(columnId);
                    var target = index + parseInt(moveButton.dataset.direction, 10);
                    if (index < 0 || target < 0 || target >= ids.length) {
                        return;
                    }
                    var moved = ids.splice(index, 1)[0];
                    ids.splice(target, 0, moved);
                    // Older boards may store a review column which is now displayed as a queue.
                    var original = moveButton.closest('.kanban-board').dataset.columnOrder;
                    if (original) {
                        var visible = new Set(ids);
                        var next = 0;
                        ids = original.split(',').map(Number).map(function(id) {
                            return visible.has(id) ? ids[next++] : id;
                        });
                    }
                    columnRequest('mod_kanban_reorder_columns', {
                        kanbanid: parseInt(kanbanid),
                        columnids: ids
                    }).done(function() {
                        window.location.reload();
                    }).fail(notification.exception);
                }
            });

            document.addEventListener('click', function(e) {
                if (e.target.closest && e.target.closest('[data-column-dismiss]')) {
                    closeColumnModal();
                    return;
                }
                if (!(e.target.closest && e.target.closest('#btn-save-column'))) {
                    return;
                }
                var id = document.getElementById('column-id-input').value;
                var title = document.getElementById('column-title-input').value.trim();
                var description = document.getElementById('column-description-input').value.trim();
                var color = document.getElementById('column-color-input').value;
                var wip = parseInt(document.getElementById('column-wip-input').value, 10) || 0;
                var error = document.getElementById('column-error-alert');
                if (!title) {
                    error.textContent = getString('required');
                    error.classList.remove('d-none');
                    return;
                }
                var method = id ? 'mod_kanban_update_column' : 'mod_kanban_create_column';
                var args = {title: title, description: description, color: color, wip_limit: wip};
                if (id) {
                    args.columnid = parseInt(id, 10);
                } else {
                    args.kanbanid = parseInt(kanbanid, 10);
                }
                e.target.disabled = true;
                columnRequest(method, args).done(function() {
                    window.location.reload();
                }).fail(function(exception) {
                    error.textContent = exception.message || getString('errorgeneric');
                    error.classList.remove('d-none');
                    e.target.disabled = false;
                });
            });

            // ==========================================
            // 4. DELETE CARD
            // ==========================================
            document.querySelectorAll('.btn-delete-card').forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    var cardId = this.dataset.cardid;
                    if (confirm(getString('confirmdeletecard'))) {
                        ajax.call([{
                            methodname: 'mod_kanban_delete_card',
                            args: {
                                expectedmodified: Number(btn.closest('.kanban-card').dataset.timemodifiedraw),
                                cardid: parseInt(cardId),
                                cmid: parseInt(cmid)
                            }
                        }])[0].done(function(response) {
                            if (response.status) {
                                window.location.reload();
                            }
                        }).fail(notification.exception);
                    }
                });
            });

            // Dashboard deep link: open the requested card detail after all handlers are ready.
            if (autoOpenCardId) {
                var autoOpenCard = document.querySelector(
                    '.kanban-card[data-cardid="' + parseInt(autoOpenCardId, 10) + '"]'
                );
                if (autoOpenCard) {
                    autoOpenCard.scrollIntoView({behavior: 'smooth', block: 'center'});
                    openDetailModal(autoOpenCard, autoOpenCommentId ? 'feedback' : (autoOpenSubtaskId ? 'subtasks' : 'overview'));
                    if (autoOpenTab === 'contribution') {
                        var contributionTab = document.querySelector('[data-contrib-tab="contribution"]');
                        if (contributionTab) {
                            contributionTab.click();
                        }
                    }
                }
            }
        }
    };
});
