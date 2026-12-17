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
            var draggedCard = null;
            var isDragging = false;

            // Search and quick filters keep dense course boards scannable without a reload.
            var searchInput = document.getElementById('kanban-search-input');
            var groupSearchInput = document.getElementById('kanban-group-search-input');
            var studentSearchInput = document.getElementById('kanban-student-search-input');
            var filterButtons = document.querySelectorAll('[data-kanban-filter]');
            var filterStatus = document.getElementById('kanban-filter-status');
            var activeFilter = 'all';

            function syncGroupLeaderOptions(assigneeBox, leaderBox) {
                if (!assigneeBox || !leaderBox) {
                    return;
                }
                var selectedIds = Array.from(assigneeBox.querySelectorAll('input[type="checkbox"]:checked'))
                    .map(function(box) { return box.value; });
                Array.from(leaderBox.querySelectorAll('input[type="checkbox"]')).forEach(function(option) {
                    option.disabled = selectedIds.indexOf(option.value) === -1;
                    if (option.disabled) {
                        option.checked = false;
                    }
                });
            }

            function getSelectedGroupLeaderId(containerId) {
                var selected = document.querySelector('#' + containerId + ' input[type="checkbox"]:checked');
                return selected ? parseInt(selected.value, 10) || 0 : 0;
            }

            document.addEventListener('change', function(e) {
                if (e.target.matches('#card-group-leader input[type="checkbox"]:checked')) {
                    e.target.closest('.kanban-assignee-list').querySelectorAll('input[type="checkbox"]')
                        .forEach(function(box) {
                            if (box !== e.target) {
                                box.checked = false;
                            }
                        });
                } else if (e.target.matches('#edit-card-group-leader input[type="checkbox"]:checked')) {
                    e.target.closest('.kanban-assignee-list').querySelectorAll('input[type="checkbox"]')
                        .forEach(function(box) {
                            if (box !== e.target) {
                                box.checked = false;
                            }
                        });
                } else if (e.target.matches('#card-assignee-input input[type="checkbox"]')) {
                    syncGroupLeaderOptions(document.getElementById('card-assignee-input'),
                        document.getElementById('card-group-leader'));
                } else if (e.target.matches('#edit-card-assignee-input input[type="checkbox"]')) {
                    syncGroupLeaderOptions(document.getElementById('edit-card-assignee-input'),
                        document.getElementById('edit-card-group-leader'));
                }
            });

            function applyBoardFilters() {
                var taskQuery = searchInput ? searchInput.value.trim().toLocaleLowerCase() : '';
                var groupQuery = groupSearchInput ? groupSearchInput.value.trim().toLocaleLowerCase() : '';
                var studentQuery = studentSearchInput ? studentSearchInput.value.trim().toLocaleLowerCase() : '';
                var visible = 0;
                document.querySelectorAll('.kanban-card').forEach(function(card) {
                    var taskText = ((card.dataset.title || '') + ' ' + (card.dataset.description || '')).toLocaleLowerCase();
                    var groupText = (card.dataset.group || '').toLocaleLowerCase();
                    var studentText = (card.dataset.assignees || '').toLocaleLowerCase();
                    var matchesSearch = (!taskQuery || taskText.indexOf(taskQuery) !== -1) &&
                        (!groupQuery || groupText.indexOf(groupQuery) !== -1) &&
                        (!studentQuery || studentText.indexOf(studentQuery) !== -1);
                    var matchesQuick = activeFilter === 'all' ||
                        (activeFilter === 'mine' && card.dataset.mine === '1') ||
                        (activeFilter === 'soon' && card.dataset.soon === '1') ||
                        (activeFilter === 'overdue' && card.dataset.overdue === '1') ||
                        (activeFilter === 'unassigned' && card.dataset.unassigned === '1');
                    card.hidden = !(matchesSearch && matchesQuick);
                    if (!card.hidden) {
                        visible++;
                    }
                });
                var hasActiveFilter = Boolean(taskQuery || groupQuery || studentQuery || activeFilter !== 'all');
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
            if (groupSearchInput) {
                groupSearchInput.addEventListener('input', applyBoardFilters);
            }
            if (studentSearchInput) {
                studentSearchInput.addEventListener('input', applyBoardFilters);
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
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        openDetailModal(this);
                    }
                });
                card.addEventListener('dragstart', function(e) {
                    isDragging = true;
                    draggedCard = this;
                    this.classList.add('dragging');
                    e.dataTransfer.setData('text/plain', this.dataset.cardid);
                });

                card.addEventListener('dragend', function() {
                    this.classList.remove('dragging');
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
                        var afterElement = Array.from(this.querySelectorAll('.kanban-card:not(.dragging)'))
                            .find(function(card) {
                                var rect = card.getBoundingClientRect();
                                return e.clientY < rect.top + rect.height / 2;
                            });
                        if (afterElement) {
                            this.insertBefore(draggedCard, afterElement);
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
                        var newPosition = Array.from(this.querySelectorAll('.kanban-card'))
                            .indexOf(draggedCard);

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
                                newposition: newPosition
                            }
                        }])[0].done(function(response) {
                            if (response.status) {
                                window.location.reload();
                            }
                        }).fail(notification.exception);
                    }
                });
            });

            // ==========================================
            // 2. ADD CARD MODAL
            // ==========================================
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
                var groupLeaderBox = document.getElementById('card-group-leader');
                if (groupLeaderBox) {
                    groupLeaderBox.querySelectorAll('input[type="checkbox"]').forEach(function(checkbox) {
                        checkbox.checked = false;
                    });
                }
                attachmentsInput = document.getElementById('card-attachments-input');
                if (attachmentsInput) {
                    attachmentsInput.value = '';
                }
                var assigneeBox = document.getElementById('card-assignee-input');
                if (assigneeBox) {
                    Array.from(assigneeBox.querySelectorAll('input[type="checkbox"]')).forEach(function(box) {
                        box.checked = false;
                    });
                }
                syncGroupLeaderOptions(assigneeBox, groupLeaderBox);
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
                    var addWork = document.getElementById('detail-subtask-add');
                    delete addWork.dataset.editSubtaskid;
                    addWork.textContent = 'Giao phần việc';
                    document.getElementById('detail-memberwork-create').open = false;
                    ['kb-team-progress', 'kb-review-summary', 'detail-action-message', 'detail-contribution-message']
                        .forEach(function(id) {
                            var element = document.getElementById(id);
                            if (element) { element.textContent = ''; }
                        });
                }
                detailModal.dataset.cardid = cardId;
                document.getElementById('kb-context').textContent = cardElement.dataset.group || '';
                detailModal.classList.toggle('kb-reviewing', cardElement.dataset.workflowstate === 'review' &&
                    Boolean(document.getElementById('detail-approve')));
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

                ajax.call([{
                    methodname: 'mod_kanban_get_card_files',
                    args: {cardid: parseInt(cardId), cmid: parseInt(cmid)}
                }])[0].done(function(response) {
                    if (!attachmentsEl || detailModal.dataset.cardid !== cardId) {
                        return;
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
                        return preview + '<div class="kanban-file-row border-bottom py-2">' +
                            '<a href="' + escapeHtml(file.url) + '" target="_blank" ' +
                            'class="kanban-file-name text-primary text-decoration-underline">' +
                            escapeHtml(file.filename) + '</a><small class="kanban-file-kind text-muted">' +
                            escapeHtml(fileLabel) + ' (' + (file.size || 0) + ' bytes)</small>' +
                            '<span class="kanban-file-actions">' + deleteButton + '</span></div>';
                    }).join('');
                }).fail(function() {
                    if (attachmentsEl) {
                        attachmentsEl.innerHTML = '<span class="text-muted">' + getString('fileloaderror') + '</span>';
                    }
                });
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
                var boardRoot = document.querySelector('.kanban-board-container');
                var canManageCards = boardRoot && boardRoot.dataset.canmanage === '1';
                var memberworkCreate = document.getElementById('detail-memberwork-create');
                if (memberworkCreate) {
                    // Keep hidden until the server returns the authoritative permission.
                    memberworkCreate.classList.add('d-none');
                }
                var isGroupLeader = boardRoot && boardRoot.dataset.currentuserid === cardElement.dataset.groupleaderid;
                document.querySelectorAll('#modalCardDetail .group-submission-control').forEach(function(control) {
                    control.classList.toggle('d-none', !canManageCards && !isGroupLeader);
                });
                var detailFileInput = document.getElementById('detail-file-input');
                if (detailFileInput && !canManageCards && !isGroupLeader) {
                    detailFileInput.value = '';
                }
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
                    workflowSelect.value = cardElement.dataset.workflowstate || 'notstarted';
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

            function loadContribution(cardId) {
                var subtasksEl = document.getElementById('detail-subtasks');
                var contributionEl = document.getElementById('detail-contribution');
                if (!subtasksEl || !contributionEl) { return; }
                subtasksEl.innerHTML = '<div class="text-muted">' + escapeHtml(getString('loading')) + '</div>';
                contributionEl.innerHTML = '<div class="text-muted">' + escapeHtml(getString('loading')) + '</div>';
                ajax.call([{methodname: 'mod_kanban_get_card_contribution', args: {cardid: parseInt(cardId, 10), cmid: parseInt(cmid, 10)}}])[0]
                    .done(function(data) {
                        if (String(cardId) !== detailModal.dataset.cardid) { return; }
                        currentContribution = data;
                        var approved = data.subtasks.filter(function(work) { return work.status === 'accepted'; }).length;
                        var count = data.subtasks.length;
                        var progress = count ? '<strong>' + approved + '/' + count + ' đã duyệt</strong>' +
                            '<progress max="' + count + '" value="' + approved + '"></progress>' : '';
                        document.getElementById('kb-team-progress').innerHTML = progress;
                        document.getElementById('kb-review-summary').innerHTML = progress +
                            (detailModal.classList.contains('kb-reviewing') ? data.subtasks.map(function(work) {
                                return '<div class="kb-summary-line"><b>' + escapeHtml(work.assigneename) +
                                    '</b><br>' + escapeHtml(work.title) + ' · ' + escapeHtml(work.statuslabel) + '</div>';
                            }).join('') : '');
                        var assigneeselect = document.getElementById('detail-subtask-assignee');
                        if (assigneeselect) {
                            assigneeselect.innerHTML = data.canmanagework ? data.members.map(function(m) {
                                return '<option value="' + m.userid + '">' + escapeHtml(m.name) + '</option>';
                            }).join('') : '<option value="">Chọn thành viên</option>';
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
                                '<span class="badge ' + statusclass + '">' + escapeHtml(s.statuslabel) + '</span><span class="small text-muted ms-auto">Phụ trách: ' + escapeHtml(s.assigneename) + '</span>';
                            if (s.duedate) { html += '<span class="small text-muted">Hạn: ' + new Date(s.duedate * 1000).toLocaleDateString() + '</span>'; }
                            html += '</summary><div class="kb-work-body"><div class="kb-tools">';
                            if (s.canmanage) {
                                html += '<button type="button" class="btn btn-sm btn-outline-secondary" data-edit-memberwork="' + s.id + '">Sửa</button>' +
                                    '<button type="button" class="btn btn-sm btn-outline-danger" data-subtask-delete="' + s.id + '">Xóa</button>';
                            }
                            html += '</div>';
                            if (s.description) { html += '<div class="mt-2">' + escapeHtml(s.description).replace(/\n/g, '<br>') + '</div>'; }
                            if (s.submittedtime) {
                                html += '<div class="small text-muted mt-2">Nộp bởi ' + escapeHtml(s.submittedby) + ' · ' + new Date(s.submittedtime * 1000).toLocaleString() + '</div>';
                            }
                            if (s.submissioncontent) { html += '<div class="bg-light rounded p-2 mt-2" style="white-space:pre-wrap">' + escapeHtml(s.submissioncontent) + '</div>'; }
                            if (s.submissionurl) { html += '<div class="mt-2"><a href="' + escapeHtml(s.submissionurl) + '" target="_blank" rel="noopener">Mở đường dẫn kết quả</a></div>'; }
                            if (s.files.length) { html += '<ul class="small mt-2 mb-0">' + s.files.map(function(file) {
                                return '<li><a href="' + escapeHtml(file.url) + '">' + escapeHtml(file.name) + '</a>' +
                                    (file.canremove ? ' <button type="button" class="btn btn-link btn-sm text-danger p-0" data-memberwork-file-delete="' + s.id + '" data-filehash="' + escapeHtml(file.hash) + '">Xóa</button>' : '') + '</li>';
                            }).join('') + '</ul>'; }
                            if (s.reviewcomment) { html += '<div class="alert alert-warning mt-2 mb-0"><strong>Phản hồi:</strong> ' + escapeHtml(s.reviewcomment) +
                                (s.reviewedby ? '<div class="small">' + escapeHtml(s.reviewedby) + (s.reviewedtime ? ' · ' + new Date(s.reviewedtime * 1000).toLocaleString() : '') + '</div>' : '') + '</div>'; }
                            if (s.cansubmit) {
                                html += '<div class="kb-submit"><h5><i class="fa fa-upload"></i> Nộp phần việc</h5><label class="form-label">Nội dung kết quả</label><textarea class="form-control mb-2" rows="3" data-memberwork-content="' + s.id + '" placeholder="Nhập kết quả phần việc của bạn">' + escapeHtml(s.submissioncontent) + '</textarea>' +
                                    '<label class="form-label">Đường dẫn (nếu có)</label><input class="form-control mb-2" type="url" data-memberwork-url="' + s.id + '" value="' + escapeHtml(s.submissionurl) + '">' +
                                    '<label class="form-label">Tệp kết quả (nếu có)</label><input class="form-control mb-2" type="file" multiple data-memberwork-files="' + s.id + '">' +
                                    '<button type="button" class="btn btn-primary btn-sm" data-memberwork-submit="' + s.id + '">Nộp phần việc</button></div>';
                            }
                            if (s.canreview) {
                                html += '<div class="border-top mt-3 pt-3"><label class="form-label">Nhận xét / yêu cầu bổ sung</label><textarea class="form-control mb-2" rows="2" data-memberwork-review-comment="' + s.id + '"></textarea>';
                                if (s.status === 'submitted') {
                                    html += '<button type="button" class="btn btn-outline-success btn-sm me-2" data-memberwork-decision="accepted" data-subtaskid="' + s.id + '">Chấp nhận</button>';
                                }
                                html += '<button type="button" class="btn btn-outline-warning btn-sm" data-memberwork-decision="revision" data-subtaskid="' + s.id + '">Yêu cầu bổ sung</button></div>';
                            }
                            html += '<div class="border-top mt-3 pt-3"><strong>Trò chuyện phần việc</strong>';
                            html += s.messages.length ? '<div class="small mt-2">' + s.messages.map(function(message) {
                                return '<div class="mb-2"><strong>' + escapeHtml(message.author) + '</strong> · ' + new Date(message.timecreated * 1000).toLocaleString() +
                                    '<div class="rounded bg-light p-2" style="white-space:pre-wrap">' + escapeHtml(message.message) + '</div></div>';
                            }).join('') + '</div>' : '<div class="small text-muted mt-2">Chưa có trao đổi.</div>';
                            if (s.cancomment) {
                                html += '<div class="input-group mt-2"><input type="text" class="form-control" data-memberwork-message="' + s.id + '" maxlength="2000" placeholder="Trao đổi hoặc yêu cầu bổ sung"><button type="button" class="btn btn-outline-primary" data-memberwork-message-send="' + s.id + '">Gửi</button></div>';
                            }
                            html += '</div>';
                            return html + '</div></details>';
                        }).join('') : '<div class="text-muted">Chưa có phần việc thành viên.</div>';
                        if (autoOpenSubtaskId) {
                            var targetWork = document.getElementById('memberwork-' + parseInt(autoOpenSubtaskId, 10));
                            if (targetWork) {
                                targetWork.scrollIntoView({behavior: 'smooth', block: 'center'});
                                targetWork.classList.add('border-primary');
                            }
                        }
                        if (!data.hasdata) {
                            contributionEl.innerHTML = '<div class="text-muted">Chưa có bằng chứng đóng góp.</div>';
                        } else {
                            contributionEl.innerHTML = data.members.map(function(m) {
                                var evidence = '<div class="mb-3 border-bottom pb-2"><div class="d-flex justify-content-between"><strong>' + escapeHtml(m.name) + '</strong>' +
                                    (m.adjusted ? '<strong>' + m.percent.toFixed(1) + '% (GV điều chỉnh)</strong>' : '<span class="text-muted">Chưa có tỷ lệ GV điều chỉnh</span>') + '</div>' +
                                    '<small class="text-muted">Phần việc: ' + m.accepted + '/' + m.deliverables + ' được chấp nhận · ' + m.submitted + ' đã nộp · ' + m.revision + ' cần bổ sung · ' +
                                    m.events + ' hoạt động</small>' +
                                    (m.adjusted ? '<div class="small text-muted">Lý do: ' + escapeHtml(m.adjustmentnote) +
                                        ' · Người chỉnh: ' + escapeHtml(m.adjustedby) + (m.adjustedtime ? ' · ' + new Date(m.adjustedtime * 1000).toLocaleString() : '') + '</div>' : '') + '</div>';
                                return evidence;
                            }).join('');
                        }
                        if (data.canmanage && data.members.length) {
                            var adjust = '<div class="border rounded p-3 mt-3"><strong>Điều chỉnh của giảng viên</strong><div class="small text-muted mb-2">Tỷ lệ chỉ do giảng viên nhập; tổng phải bằng 100%. Phút và hoạt động chỉ là bằng chứng tham khảo.</div>';
                            data.members.forEach(function(m) {
                                var value = m.adjusted ? m.percent.toFixed(2) : '';
                                adjust += '<label class="form-label small mb-1">' + escapeHtml(m.name) + ' (%)</label><input class="form-control form-control-sm mb-2" type="number" min="0" max="100" step="0.01" data-adjust-user="' + m.userid + '" value="' + value + '">';
                            });
                            adjust += '<input class="form-control form-control-sm mb-2" id="detail-adjust-note" placeholder="Lý do điều chỉnh"><button type="button" class="btn btn-sm btn-outline-warning" id="detail-adjust-save">Lưu điều chỉnh</button></div>';
                            contributionEl.insertAdjacentHTML('beforeend', adjust);
                        }
                        if (data.adjusthistory.length) {
                            var historyhtml = '<div class="border rounded p-3 mt-3"><strong>Lịch sử điều chỉnh tỷ lệ</strong><ul class="small mt-2 mb-0">';
                            data.adjusthistory.forEach(function(entry) {
                                historyhtml += '<li>' + escapeHtml(entry.member) + ': ' + entry.percent.toFixed(2) + '% · ' +
                                    escapeHtml(entry.setby) + ' · ' + new Date(entry.timecreated * 1000).toLocaleString() + ' · ' +
                                    escapeHtml(entry.note) + '</li>';
                            });
                            contributionEl.insertAdjacentHTML('beforeend', historyhtml + '</ul></div>');
                        }
                        if (data.activities.length) {
                            var activityhtml = '<div class="border rounded p-3 mt-3"><strong>Lịch sử hoạt động có liên quan</strong><ul class="small mt-2 mb-0">';
                            data.activities.forEach(function(activity) {
                                activityhtml += '<li>' + escapeHtml(activity.actor) + ' · ' + escapeHtml(activity.label) +
                                    (activity.details ? ' · ' + escapeHtml(activity.details) : '') + ' · ' +
                                    new Date(activity.timecreated * 1000).toLocaleString() + '</li>';
                            });
                            contributionEl.insertAdjacentHTML('beforeend', activityhtml + '</ul></div>');
                        }
                    }).fail(function(error) {
                        var errorcode = error && (error.errorcode || error.exception || error.error);
                        var detail = errorcode ? ' Mã lỗi: ' + errorcode + '.' : '';
                        if (error) { console.error('Kanban member-work request failed', error); }
                        subtasksEl.innerHTML = '<div class="text-danger">Không tải được phần việc thành viên.' + escapeHtml(detail) + ' Hãy kiểm tra cập nhật Moodle/cache.</div>';
                        contributionEl.innerHTML = '<div class="text-danger">Không tải được dữ liệu đóng góp.' + escapeHtml(detail) + '</div>';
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
                var editAssigneeBox = document.getElementById('edit-card-assignee-input');
                if (editAssigneeBox) {
                    Array.from(editAssigneeBox.querySelectorAll('input[type="checkbox"]')).forEach(function(box) {
                        box.checked = selectedIds.indexOf(box.value) !== -1;
                    });
                }
                var editLeaderBox = document.getElementById('edit-card-group-leader');
                if (editLeaderBox) {
                    editLeaderBox.querySelectorAll('input[type="checkbox"]').forEach(function(checkbox) {
                        checkbox.checked = checkbox.value === (cardElement.dataset.groupleaderid || '');
                    });
                }
                syncGroupLeaderOptions(editAssigneeBox, editLeaderBox);
                if (editErrorAlert) {
                    editErrorAlert.classList.add('d-none');
                    editErrorAlert.innerText = '';
                }
                editModal.style.display = 'block';
                editModal.classList.add('show');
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
                if (e.key === 'Escape') {
                    if (detailModal && detailModal.classList.contains('show')) {
                        closeDetailModal();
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
                    var newGroupLeaderId = getSelectedGroupLeaderId('edit-card-group-leader');
                    editErrorAlert = document.getElementById('edit-card-error-alert');
                    if (!newTitle) {
                        editErrorAlert.innerText = getString('required');
                        editErrorAlert.classList.remove('d-none');
                        return;
                    }
                    if (!newGroupLeaderId || newAssigneeIds.indexOf(newGroupLeaderId) === -1) {
                        editErrorAlert.innerText = getString('group_leader_must_be_assignee');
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
                            cmid: parseInt(cmid),
                            title: newTitle,
                            description: newDesc,
                            duedate: newDuedateTimestamp,
                            submissionurl: newUrl,
                            assignees: newAssigneeIds,
                            group_leaderid: newGroupLeaderId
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
                            comment: document.getElementById('kb-review-note').value.trim(),
                            submissionurl: document.getElementById('detail-submission-url-input').value.trim()
                        }
                    }])[0].done(function() {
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
                            comment: feedback
                        }
                    }])[0].done(function() {
                        window.location.href = M.cfg.wwwroot + '/mod/kanban/dashboard.php?id=' +
                            parseInt(cmid, 10) + '&group=' + parseInt(currentGroupId || 0, 10);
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
                    }).then(function() {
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
                    args: {cardid: parseInt(cardId), cmid: parseInt(cmid), filehash: fileHash}
                }])[0].done(function() {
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
                        document.getElementById('detail-subtask-title').value = editItem.title;
                        document.getElementById('detail-subtask-description').value = editItem.description;
                        document.getElementById('detail-subtask-assignee').value = editItem.assigneeid;
                        document.getElementById('detail-subtask-duedate').value = editItem.duedate
                            ? memberworkHelpers.formatDateInput(editItem.duedate) : '';
                        document.getElementById('detail-subtask-add').dataset.editSubtaskid = editId;
                        document.getElementById('detail-subtask-add').textContent = 'Lưu thay đổi';
                        document.getElementById('detail-memberwork-create').open = true;
                        document.getElementById('detail-memberwork-create').scrollIntoView({behavior: 'smooth', block: 'center'});
                    }
                    return;
                }
                if (e.target.matches('#detail-subtask-add')) {
                    var title = document.getElementById('detail-subtask-title').value.trim();
                    var assignee = parseInt(document.getElementById('detail-subtask-assignee').value, 10) || 0;
                    var description = document.getElementById('detail-subtask-description').value.trim();
                    var duevalue = document.getElementById('detail-subtask-duedate').value;
                    var duedate = duevalue ? Math.floor(new Date(duevalue + 'T23:59:59').getTime() / 1000) : 0;
                    var saveButton = document.getElementById('detail-subtask-add');
                    var editSubtaskId = parseInt(saveButton.dataset.editSubtaskid, 10) || 0;
                    if (!title || !assignee) { showContributionMessage('Nhập tên và chọn người phụ trách phần việc.', true); return; }
                    saveButton.disabled = true;
                    ajax.call([{methodname: 'mod_kanban_save_subtask', args: {
                        cardid: parseInt(detailModal.dataset.cardid, 10), cmid: parseInt(cmid, 10), subtaskid: editSubtaskId,
                        title: title, assigneeid: assignee, description: description, duedate: duedate
                    }}])[0]
                        .done(function() {
                            document.getElementById('detail-subtask-title').value = '';
                            document.getElementById('detail-subtask-description').value = '';
                            document.getElementById('detail-subtask-duedate').value = '';
                            delete saveButton.dataset.editSubtaskid;
                            saveButton.textContent = 'Giao phần việc';
                            showContributionMessage(getString(editSubtaskId ? 'memberwork_updated' : 'subtask_saved'), false);
                            loadContribution(detailModal.dataset.cardid);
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
                    var uploadPromise = Promise.resolve();
                    if (resultFiles.length) {
                        var memberWorkForm = new FormData();
                        memberWorkForm.append('cmid', cmid);
                        memberWorkForm.append('subtaskid', submitId);
                        memberWorkForm.append('sesskey', M.cfg.sesskey);
                        Array.from(resultFiles).forEach(function(file) { memberWorkForm.append('attachments[]', file); });
                        uploadPromise = fetch(M.cfg.wwwroot + '/mod/kanban/upload_member_work_file.php', {
                            method: 'POST', body: memberWorkForm, credentials: 'same-origin'
                        }).then(function(response) {
                            return response.json().then(function(data) {
                                if (!response.ok || !data.status) { throw new Error(data.message || getString('errorgeneric')); }
                            });
                        });
                    }
                    uploadPromise.then(function() {
                        return ajax.call([{methodname: 'mod_kanban_submit_member_work', args: {
                            subtaskid: submitId, cmid: parseInt(cmid, 10), content: resultContent, url: resultUrl
                        }}])[0];
                    }).then(function() {
                        showContributionMessage('Đã nộp phần việc thành công.', false);
                        loadContribution(detailModal.dataset.cardid);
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
                        showContributionMessage('Nhập nội dung cần bổ sung trước khi trả phần việc.', true);
                        return;
                    }
                    reviewWork.disabled = true;
                    ajax.call([{methodname: 'mod_kanban_review_member_work', args: {
                        subtaskid: reviewId, cmid: parseInt(cmid, 10), decision: reviewWork.dataset.memberworkDecision, comment: reviewNote
                    }}])[0].done(function() {
                        showContributionMessage(reviewWork.dataset.memberworkDecision === 'accepted' ? 'Đã chấp nhận phần việc.' : 'Đã yêu cầu bổ sung phần việc.', false);
                        loadContribution(detailModal.dataset.cardid);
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
                    if (!messageText) { showContributionMessage('Nhập nội dung trao đổi.', true); return; }
                    sendWorkMessage.disabled = true;
                    ajax.call([{methodname: 'mod_kanban_send_member_work_message', args: {
                        subtaskid: messageWorkId, cmid: parseInt(cmid, 10), message: messageText
                    }}])[0].done(function() {
                        showContributionMessage('Đã lưu tin nhắn trao đổi.', false);
                        loadContribution(detailModal.dataset.cardid);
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
                        cmid: parseInt(cmid, 10), filehash: deleteWorkFile.dataset.filehash
                    }}])[0].done(function() {
                        showContributionMessage('Đã xóa tệp khỏi kết quả đang chỉnh sửa.', false);
                        loadContribution(detailModal.dataset.cardid);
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
                    if (!note || Math.abs(total - 100) > 0.01) { showContributionMessage('Cần ghi lý do và tổng tỷ lệ đúng 100%.', true); return; }
                    ajax.call([{methodname: 'mod_kanban_set_contribution_adjust', args: {cardid: parseInt(detailModal.dataset.cardid, 10), cmid: parseInt(cmid, 10), adjustments: adjustments, note: note}}])[0]
                        .done(function() {
                            showContributionMessage(getString('contribution_adjustment_saved'), false);
                            loadContribution(detailModal.dataset.cardid);
                        })
                        .fail(function(error) { showContributionMessage(error && error.message, true); });
                    return;
                }
                var deleteSubtask = e.target.closest && e.target.closest('[data-subtask-delete]');
                if (deleteSubtask) {
                    ajax.call([{methodname: 'mod_kanban_delete_subtask', args: {subtaskid: parseInt(deleteSubtask.dataset.subtaskDelete, 10), cmid: parseInt(cmid, 10)}}])[0]
                        .done(function() {
                            showContributionMessage(getString('subtask_deleted'), false);
                            loadContribution(detailModal.dataset.cardid);
                        })
                        .fail(function(error) { showContributionMessage(error && error.message, true); });
                    return;
                }
                var btn = e.target.closest && e.target.closest('.btn-open-modal');
                if (btn) {
                    e.preventDefault();
                    var colId = btn.dataset.columnid;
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
                        loadContribution(detailModal.dataset.cardid);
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

                    var groupLeaderId = getSelectedGroupLeaderId('card-group-leader');
                    if (!duedateStr || !assigneeIds.length) {
                        errorAlert.innerText = getString('error_assignment_fields_required');
                        errorAlert.classList.remove('d-none');
                        return;
                    }
                    if (!groupLeaderId || assigneeIds.indexOf(groupLeaderId) === -1) {
                        errorAlert.innerText = getString('group_leader_must_be_assignee');
                        errorAlert.classList.remove('d-none');
                        return;
                    }
                    var taskUrl = document.getElementById('card-url-input').value.trim();
                    var formData = new FormData();
                    formData.append('kanbanid', kanbanid);
                    formData.append('columnid', columnId);
                    formData.append('cmid', cmid);
                    formData.append('title', title);
                    formData.append('description', desc);
                    formData.append('duedate', duedateTimestamp);
                    formData.append('taskurl', taskUrl);
                    formData.append('sesskey', M.cfg.sesskey);
                    assigneeIds.forEach(function(assigneeId) {
                        formData.append('assignees[]', assigneeId);
                    });
                    formData.append('group_leaderid', groupLeaderId);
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
                        errorAlert.innerText = error.message || getString('errorgeneric');
                        errorAlert.classList.remove('d-none');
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
            function closeColumnModal() {
                if (!columnModal) {
                    return;
                }
                columnModal.classList.remove('show');
                columnModal.style.display = 'none';
                columnModal.setAttribute('aria-hidden', 'true');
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
                var addButton = e.target.closest && e.target.closest('.btn-add-column');
                var editButton = e.target.closest && e.target.closest('.btn-edit-column');
                var deleteButton = e.target.closest && e.target.closest('.btn-delete-column');
                var moveButton = e.target.closest && e.target.closest('.btn-move-column');

                if (addButton || editButton) {
                    openColumnModal(editButton ? editButton.dataset : {});
                    return;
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
