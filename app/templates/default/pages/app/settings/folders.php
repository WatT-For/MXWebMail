		<!-- Dossiers -->
		<div data-bind="visible: tab()==='folders'" style="display:none">
			<h5><?= $t('settings.folders') ?></h5>
			<ul class="nav nav-tabs mb-3">
				<li class="nav-item"><a class="nav-link" href="#/@settings/folders/manage"
					data-bind="css:{active: foldersTab()==='manage'}"><?= $t('settings.folders_manage') ?></a></li>
				<li class="nav-item"><a class="nav-link" href="#/@settings/folders/roles"
					data-bind="css:{active: foldersTab()==='roles'}"><?= $t('settings.folders_roles') ?></a></li>
				<li class="nav-item"><a class="nav-link" href="#/@settings/folders/import"
					data-bind="css:{active: foldersTab()==='import'}"><?= $t('app.import_eml') ?></a></li>
			</ul>
			<div data-bind="visible: foldersTab()==='manage'" style="display:none">
				<div class="card"><div class="card-body">
					<p class="text-muted small"><?= $t('settings.folders_notify_help') ?></p>
					<table class="table table-hover table-sm align-middle settings-folders">
						<thead class="table-light"><tr>
							<th class="text-center text-nowrap" style="width:1%"><?= $t('settings.folders_display') ?></th>
							<th class="text-center text-nowrap" style="width:1%"><?= $t('settings.folders_watch') ?></th>
							<th><?= $t('settings.folders') ?></th>
							<th class="text-end text-nowrap" style="width:1%; display:none"
								data-bind="visible: hasFolderSize"><?= $t('common.size') ?></th>
							<th style="width:1%"></th>
						</tr></thead>
						<tbody data-bind="foreach: notifyChecks">
							<tr>
								<td class="text-center">
									<div class="form-check form-switch m-0 d-inline-block">
										<input class="form-check-input" type="checkbox" role="switch"
											data-bind="checked: folder.shown, disable: isSystem,
												event: { change: $parent.persistFolderVisibility },
												attr: { id: 'df-' + $index() }">
									</div>
								</td>
								<td class="text-center">
									<input class="form-check-input" type="checkbox"
										data-bind="checked: checked, disable: isInbox, attr: { id: 'nf-' + $index() }">
								</td>
								<td>
									<label data-bind="text: label, attr: { for: 'nf-' + $index() },
										style: { paddingLeft: (depth * 1.25) + 'rem' }"></label>
									<!-- ko if: isInbox --><span class="text-muted small ms-1"><?= $t('settings.folders_notify_inbox') ?></span><!-- /ko -->
								</td>
								<td class="text-end text-nowrap" style="display:none"
									data-bind="visible: $parent.hasFolderSize, text: folder.sizeLabel"></td>
								<td class="text-end text-nowrap">
									<button class="btn btn-sm btn-icon btn-outline-secondary" style="display:none"
										data-bind="visible: !isSystem, click: () => $root.folderList.renameFolder($data.folder), tooltip: 'app.rename'"><i class="fa-solid fa-pen"></i></button>
									<button class="btn btn-sm btn-icon btn-outline-secondary" style="display:none"
										data-bind="visible: !isSystem && $root.imapCaps().acl, click: () => $root.folderList.editAcl($data.folder), tooltip: 'folders.acl_title'"><i class="fa-solid fa-user-lock"></i></button>
									<button class="btn btn-sm btn-icon btn-outline-danger" style="display:none"
										data-bind="visible: !isSystem && $root.features().dangerous_actions !== false, click: () => $root.folderList.deleteFolder($data.folder), tooltip: 'common.delete'"><i class="fa-solid fa-trash"></i></button>
								</td>
							</tr>
						</tbody>
					</table>
					<button class="btn btn-primary btn-sm" data-bind="click: saveNotifyFolders"><?= $t('common.save') ?></button>
				</div></div>
			</div>
			<div data-bind="visible: foldersTab()==='roles'" style="display:none">
				<div class="card"><div class="card-body">
					<p class="text-muted small"><?= $t('settings.folders_help') ?></p>
					<!-- ko foreach: folderRoles -->
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm" data-bind="text: $root.t($data.label)"></label>
						<div class="col-md-8">
							<select class="form-select form-select-sm" data-bind="options: $parent.roleOptions($data),
								optionsText: 'label', optionsValue: 'value', value: $data.value"></select>
						</div>
					</div>
					<!-- /ko -->
					<button class="btn btn-primary btn-sm" data-bind="click: saveFolderRoles"><?= $t('common.save') ?></button>
				</div></div>
			</div>
			<div data-bind="visible: foldersTab()==='import'" style="display:none">
				<div class="card"><div class="card-body">
					<p class="text-muted small"><?= $t('settings.import_eml_help') ?></p>
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm" for="eml-target"><?= $t('settings.import_folder') ?></label>
						<div class="col-md-8">
							<select class="form-select form-select-sm" id="eml-target"
								data-bind="options: importFolderOptions, optionsText: 'label',
									optionsValue: 'value', value: importFolder, disable: importBusy"></select>
						</div>
					</div>
					<label class="btn btn-sm btn-primary mb-0" data-bind="css: { disabled: importBusy }">
						<i class="fa-solid fa-file-import"></i> <?= $t('app.import_eml') ?>
						<input type="file" accept=".eml,.mbox,message/rfc822" multiple class="d-none"
							data-bind="event: { change: importEmlFiles }, disable: importBusy">
					</label>
					<span class="small text-muted ms-2" style="display:none"
						data-bind="visible: importProgress, text: importProgress"></span>
				</div></div>
			</div>
		</div>

