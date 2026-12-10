		<!-- Colonne dossiers -->
		<aside class="folder-pane" data-bind="with: folderList">
			<div class="d-flex justify-content-between align-items-center gap-2 p-2 border-bottom">
				<button class="btn btn-sm btn-primary text-truncate" style="min-width:0"
					data-bind="click: $root.compose.openNew.bind($root.compose),
						event: { dragover: $root.compose.mailBtnDragOver.bind($root.compose),
							dragleave: $root.compose.mailBtnDragLeave.bind($root.compose),
							drop: $root.compose.mailBtnDrop.bind($root.compose) }">
					<i class="fa-solid fa-pen"></i> <?= $t('app.new_message') ?>
				</button>
				<span class="d-flex gap-1">
					<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: createFolder, tooltip: 'app.new_folder'">
						<i class="fa-solid fa-plus"></i>
					</button>
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: markAllReadCurrent, tooltip: 'app.mark_all_read',
							disable: !currentFolder() || currentFolder().unread() === 0">
						<i class="fa-regular fa-envelope-open"></i>
					</button>
					<button class="btn btn-sm btn-icon btn-outline-secondary"
						data-bind="click: clearCurrent, tooltip: 'app.empty_folder',
							visible: $root.features().dangerous_actions !== false,
							disable: !currentFolder() || currentFolder().isInbox" style="display:none">
						<i class="fa-solid fa-broom"></i>
					</button>
				</span>
			</div>
			<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->
			<div class="list-group list-group-flush" data-bind="foreach: folders">
				<div class="list-group-item list-group-item-action" role="button"
					data-bind="click: $parent.select, visible: !hidden(),
						css: { active: $parent.isActive($data), 'folder-sep': $data.fullName === $parent.firstBottomName() },
						style: { paddingLeft: (8 + $data.depth * 14) + 'px' },
						event: { dragenter: $parent.folderDragOver, dragover: $parent.folderDragOver,
							dragleave: $parent.folderDragLeave, drop: $parent.folderDrop }">
					<span>
						<i class="fa-solid folder-caret" data-bind="
							css: { 'fa-chevron-down': !collapsed(), 'fa-chevron-right': collapsed(), invisible: !hasChildren },
							click: $parent.toggleCollapse, clickBubble: false,
							tooltip: { text: caretTip, placement: 'right' },
							attr: { 'aria-expanded': hasChildren ? String(!collapsed()) : null }"></i>
						<i class="fa-solid" data-bind="css: $parent.iconFor($data)"></i>
						<span data-bind="text: label"></span>
					</span>
					<span class="d-flex align-items-center">
						<span class="badge text-bg-primary" data-bind="visible: unread() > 0, text: unread" style="display:none"></span>
					</span>
				</div>
			</div>

			<!-- Quota -->
			<div class="pane-footer p-2 border-top" data-bind="with: $root.quota, visible: $root.quota.limit() > 0" style="display:none">
				<div class="progress quota-progress">
					<span class="quota-label" data-bind="text: label"></span>
					<div class="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100"
						data-bind="style: { width: pct() + '%' },
							css: { 'bg-danger': pct() >= 90, 'bg-warning': pct() >= 75 && pct() < 90 },
							attr: { 'aria-valuenow': pct() }">
						<span class="quota-label" aria-hidden="true"
							data-bind="text: label, style: { width: labelWidth }"></span>
					</div>
				</div>
			</div>
		</aside>

		<div class="pane-resizer" role="separator" aria-orientation="vertical"
			data-bind="paneResize: { size: folderPaneWidth, axis: 'x', min: 140, max: 600, save: savePaneSizes }"></div>

