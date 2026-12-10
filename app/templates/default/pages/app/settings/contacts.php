		<!-- Contacts -->
		<div data-bind="visible: tab()==='contacts'" style="display:none">
			<div class="d-flex justify-content-between mb-2">
				<h5><?= $t('settings.contacts') ?></h5>
				<div class="d-flex align-items-center gap-1">
					<input type="search" class="form-control form-control-sm w-auto" style="display:none"
						data-bind="value: contactSearch, valueUpdate: 'input', visible: contacts().length > 0"
						placeholder="<?= $t('settings.contact_search') ?>">
					<button class="btn btn-sm btn-outline-secondary" data-bind="click: exportContacts"><i class="fa-solid fa-file-export"></i> <?= $t('settings.export') ?></button>
					<label class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-file-import"></i> <?= $t('settings.import') ?><input type="file" accept=".vcf,.csv,.sqlite,.sqlite3,.db,text/vcard,text/csv,application/vnd.sqlite3,application/x-sqlite3" class="d-none" data-bind="event: {change: importContacts}"></label>
					<button class="btn btn-sm btn-primary" data-bind="click: () => editContact(null)"><i class="fa-solid fa-plus"></i> <?= $t('common.add') ?></button>
				</div>
			</div>
			<p class="text-muted small"><?= $t('settings.contacts_import_help') ?></p>
			<table class="table table-hover table-sm align-middle">
				<thead class="table-light"><tr><th><?= $t('common.name') ?></th><th>Emails</th><th><?= $t('settings.contact_groups') ?></th><th></th></tr></thead>
				<tbody data-bind="foreach: pagedContacts">
					<tr>
						<td data-bind="text: name"></td>
						<td data-bind="text: emails"></td>
						<td><!-- ko foreach: (properties && properties.categories) || [] -->
							<span class="badge text-bg-secondary me-1" data-bind="text: $data"></span>
						<!-- /ko --></td>
						<td class="text-end">
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bind="click: $parent.composeToContact, tooltip: 'settings.contact_compose',
									attr: { 'aria-label': $root.t('settings.contact_compose') }"><i class="fa-solid fa-pen-to-square"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editContact"><i class="fa-solid fa-pen"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteContact"><i class="fa-solid fa-trash"></i></button>
						</td>
					</tr>
				</tbody>
			</table>
			<div class="d-flex justify-content-end mt-1" data-bind="visible: contactsTotalPages() > 1" style="display:none">
				<div class="btn-group btn-group-sm"
					data-bind="template: {name: 'pager-tpl', data: {prev: contactsPrevPage, next: contactsNextPage, page: contactsPageEff, total: contactsTotalPages}}"></div>
			</div>
			<div class="text-center py-4" data-bind="visible: contactsLoading" style="display:none">
				<span class="spinner-border spinner-border-sm text-secondary" role="status"></span>
			</div>
		</div>

