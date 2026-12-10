		<!-- Comptes -->
		<div data-bind="visible: tab()==='accounts'" style="display:none">
			<div class="d-flex justify-content-between mb-2">
				<h5><?= $t('settings.accounts') ?></h5>
				<button class="btn btn-sm btn-primary" data-bind="click: $root.addAccount"><i class="fa-solid fa-plus"></i> <?= $t('app.add_account') ?></button>
			</div>
			<p class="text-muted small"><?= $t('settings.accounts_help') ?></p>
			<table class="table table-hover table-sm align-middle">
				<thead class="table-light"><tr><th></th><th>Email</th><th></th><th></th></tr></thead>
				<tbody data-bind="foreach: $root.accounts">
					<tr data-bind="attr: {draggable: !Number(is_default)}, css: {'mx-drag': !Number(is_default)}, event: {dragstart: $parent.accountDragStart, dragover: $parent.accountDragOver, drop: $parent.accountDrop, dragend: $parent.accountDragEnd}">
						<td class="mx-grip"><i class="fa-solid fa-grip-vertical" data-bind="visible: !Number(is_default), tooltip: 'settings.account_reorder'" style="display:none"></i></td>
						<td>
							<span data-bind="text: email"></span>
							<span class="badge text-bg-info ms-1" data-bind="visible: auth && auth !== 'password', text: auth" style="display:none"></span>
						</td>
						<td>
							<span class="badge text-bg-primary" data-bind="visible: Number(is_default)" style="display:none"><?= $t('settings.account_main') ?></span>
							<span class="badge text-bg-success ms-1" data-bind="visible: active" style="display:none"><?= $t('settings.account_active') ?></span>
						</td>
						<td class="text-end">
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editAccount, tooltip: 'settings.account_edit'"><i class="fa-solid fa-pen"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="visible: !Number(is_default), click: $parent.defaultAccount, tooltip: 'settings.account_set_default'" style="display:none"><i class="fa-solid fa-star"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="visible: !Number(is_default) && !active, click: $parent.deleteAccount, tooltip: 'common.delete'" style="display:none"><i class="fa-solid fa-trash"></i></button>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

