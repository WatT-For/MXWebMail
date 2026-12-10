		<!-- Colonne messages -->
		<section class="message-pane" data-bind="with: messageList">
			<div class="p-2 border-bottom d-flex gap-2">
				<div class="input-group input-group-sm">
					<input type="search" class="form-control" placeholder="<?= $t('app.search') ?>"
						data-bind="value: search, valueUpdate: 'input', event: { keydown: function(d,e){ if(e.key==='Enter'){ searchNow(); return false; } return true; }, search: clearSearch }">
					<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: searchNow"><i class="fa-solid fa-magnifying-glass"></i></button>
					<button class="btn btn-sm btn-icon btn-outline-secondary position-relative"
						data-bind="click: openSearch, tooltip: 'app.search.advanced'">
						<i class="fa-solid fa-filter"></i>
						<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-primary"
							style="display:none" data-bind="visible: hasSearchFilters, text: appliedFilterCount"></span>
					</button>
				</div>
				<button class="btn btn-sm btn-icon btn-outline-secondary"
					data-bind="click: refresh, disable: loading(), tooltip: 'common.refresh'">
					<i class="fa-solid fa-rotate" data-bind="css: { 'fa-spin': loading }"></i>
				</button>
				<div class="dropdown">
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bs-toggle="dropdown"
						data-bind="attr: { 'aria-label': sortTooltip }, css: { active: hasCustomSort }">
						<i class="fa-solid fa-arrow-down-wide-short" data-bind="tooltip: sortTooltip"></i>
					</button>
					<ul class="dropdown-menu dropdown-menu-end">
						<!-- ko foreach: sortOptions -->
						<li><a class="dropdown-item" href="#" data-bind="click: $parent.setSort">
							<i class="fa-solid fa-check fa-fw me-1" data-bind="visible: $parent.sort() === $data.key" style="display:none"></i>
							<span data-bind="text: $root.t($data.label)"></span>
						</a></li>
						<!-- /ko -->
						<li><hr class="dropdown-divider"></li>
						<li><a class="dropdown-item" href="#" data-bind="click: toggleThreads, visible: threadsSupported" style="display:none">
							<i class="fa-solid fa-check fa-fw me-1" data-bind="visible: useThreads" style="display:none"></i>
							<?= $t('app.threads') ?>
						</a></li>
					</ul>
				</div>
			</div>

			<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->

			<!-- Barre d'actions groupées -->
			<div class="p-1 border-bottom bg-light d-flex align-items-center gap-2">
				<input type="checkbox" class="form-check-input mt-0 flex-shrink-0 ms-1"
					data-bind="checked: allChecked, indeterminate: someChecked, enable: messages().length > 0,
						tooltip: 'app.select_all'">
				<div class="btn-group btn-group-sm">
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: () => bulkFlag('\\Seen', !checkedAllSeen()), disable: !hasChecked(),
							tooltip: checkedAllSeen() ? 'app.mark_unread' : 'app.mark_read'">
						<i data-bind="css: checkedAllSeen() ? 'fa-regular fa-envelope' : 'fa-regular fa-envelope-open'"></i>
					</button>
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: () => bulkFlag('\\Flagged', !checkedAllFlagged()), disable: !hasChecked(),
							tooltip: checkedAllFlagged() ? 'app.mark_unflagged' : 'app.mark_flagged'">
						<i class="fa-star" data-bind="css: checkedAllFlagged() ? 'fa-solid text-warning' : 'fa-regular'"></i>
					</button>
					<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: () => bulkSpam(!$root.folderList.isJunkFolder(folder())), disable: !hasChecked(), tooltip: $root.folderList.isJunkFolder(folder()) ? 'app.mark_not_spam' : 'app.mark_spam'"><i class="fa-solid fa-shield-halved"></i></button>
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: moveWithPicker, disable: !hasChecked(), tooltip: 'app.move_to'"><i class="fa-solid fa-file-export"></i></button>
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: copyWithPicker, disable: !hasChecked(), tooltip: 'app.copy_to'"><i class="fa-solid fa-copy"></i></button>
					<button class="btn btn-sm btn-icon btn-outline-secondary" style="display:none"
						data-bind="visible: $root.folderList.archiveFolder() && folder() !== $root.folderList.archiveFolder().fullName,
							click: bulkArchive, disable: !hasChecked(), tooltip: 'app.archive'"><i class="fa-solid fa-box-archive"></i></button>
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: bulkForwardAttach, disable: !hasChecked(), tooltip: 'app.forward_attach'"><i class="fa-solid fa-share"></i></button>
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: downloadEmlZip, disable: !hasChecked(), tooltip: 'app.download_eml_zip'"><i class="fa-solid fa-file-zipper"></i></button>
					<!-- ko if: $root.features().dangerous_actions !== false -->
					<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: bulkDelete, disable: !hasChecked(), tooltip: 'common.delete'"><i class="fa-solid fa-trash text-danger"></i></button>
					<!-- /ko -->
					<!-- ko foreach: $root.messageToolbar -->
					<span class="btn-group" data-bind="pluginMount: $data"></span>
					<!-- /ko -->
				</div>
			</div>

			<div class="flex-grow-1 overflow-auto">
				<table class="table table-hover table-sm align-middle mb-0">
					<colgroup><col style="width:6px"><col style="width:28px"><col><col style="width:110px"></colgroup>
					<tbody data-bind="foreach: messages">
						<tr data-bind="click: $parent.rowClick,
							css: { 'table-active': isSelected, 'message-unread': !isSeen() },
							attr: { draggable: true },
							event: { dragstart: $parent.messageDragStart, dragend: $parent.messageDragEnd }">
							<td class="p-0 msg-tag-cell"
								data-bind="style: { backgroundColor: colorTag() || 'transparent' },
									attr: { title: colorTagLabel }"></td>
							<td>
								<input type="checkbox" class="form-check-input" data-bind="checked: isChecked, click: $parent.checkClick, clickBubble: false">
							</td>
							<td>
								<div class="text-truncate" data-bind="text: fromLabel(), css: { 'ps-3': isChild }"></div>
								<div class="text-truncate">
									<i class="fa-solid fa-caret-right me-1" style="display:none;cursor:pointer"
										data-bind="visible: !isChild && threads && threads.length > 1,
											click: $parent.toggleThread, clickBubble: false,
											css: { 'fa-rotate-90': _threadOpen }"></i>
									<i class="fa-solid fa-reply me-1 text-muted" style="display:none"
										data-bind="visible: isAnswered, tooltip: 'app.answered'"></i>
									<i class="fa-solid fa-share me-1 text-muted" style="display:none"
										data-bind="visible: isForwarded, tooltip: 'app.forwarded'"></i>
									<span data-bind="text: subject"></span>
									<span class="badge text-bg-secondary ms-1" style="display:none"
										data-bind="visible: !isChild && threads && threads.length > 1, text: threads.length"></span>
									<span class="badge text-bg-info ms-1" style="display:none"
										data-bind="visible: $parent.searchScope() === 'all' && $parent.searchQuery() !== '', text: folder"></span>
								</div>
							</td>
							<td class="text-end text-nowrap text-muted small">
								<div>
									<span data-bind="text: dateLabel()"></span>
									<i class="fa-star msg-flag" data-bind="css: isFlagged() ? 'fa-solid text-warning' : 'fa-regular',
										click: $parent.toggleFlag, clickBubble: false,
										tooltip: isFlagged() ? 'app.mark_unflagged' : 'app.mark_flagged'"></i>
								</div>
								<div>
									<span data-bind="text: sizeLabel()"></span>
									<i class="fa-solid fa-paperclip ms-1" data-bind="visible: hasAttach" style="display:none"></i>
								</div>
							</td>
						</tr>
					</tbody>
				</table>
				<div class="text-center text-muted p-3 small" data-bind="visible: !loading() && messages().length === 0" style="display:none">
					<?= $t('app.no_messages') ?>
				</div>
			</div>

			<div class="pane-footer p-2 border-top justify-content-between small">
				<span class="text-muted" data-bind="text: $root.t('app.message_count', { n: total() })"></span>
				<div class="btn-group btn-group-sm"
					data-bind="template: {name: 'pager-tpl', data: {prev: prevPage, next: nextPage, page: page, total: totalPages}}"></div>
			</div>

			<!-- Voile de chargement centré sur la colonne -->
			<div class="msglist-loading" role="status" style="display:none"
				data-bind="visible: showLoader">
				<span class="spinner-border text-primary" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $t('common.loading') ?></span>
			</div>
		</section>

		<div class="pane-resizer" role="separator"
			data-bind="paneResize: { size: messagePaneSize, axis: listPaneAxis, min: listPaneMin, max: listPaneMax, save: savePaneSizes },
				attr: { 'aria-orientation': layout() === 'vertical' ? 'horizontal' : 'vertical' }"></div>

