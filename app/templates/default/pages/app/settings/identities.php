		<!-- Identités -->
		<div data-bind="visible: tab()==='identities'" style="display:none">
			<div class="d-flex justify-content-between mb-2">
				<h5><?= $t('settings.identities_title') ?></h5>
				<button class="btn btn-sm btn-primary" data-bind="click: () => editIdentity(null),
					visible: $root.features().identities !== false"><i class="fa-solid fa-plus"></i> <?= $t('common.add') ?></button>
			</div>
			<table class="table table-hover table-sm align-middle">
				<thead class="table-light"><tr><th><?= $t('common.name') ?></th><th>Email</th><th>Reply-To</th><th><?= $t('settings.default') ?></th><th></th></tr></thead>
				<tbody data-bind="foreach: identities">
					<tr>
						<td data-bind="text: name"></td>
						<td data-bind="text: email"></td>
						<td data-bind="text: reply_to"></td>
						<td><i class="fa-solid fa-check text-success" data-bind="visible: is_default" style="display:none"></i></td>
						<td class="text-end">
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.defaultIdentity, tooltip: 'settings.default'"><i class="fa-solid fa-star"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editIdentity"><i class="fa-solid fa-pen"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteIdentity"><i class="fa-solid fa-trash"></i></button>
						</td>
					</tr>
				</tbody>
			</table>
			<div class="text-center py-4" data-bind="visible: identitiesLoading" style="display:none">
				<span class="spinner-border spinner-border-sm text-secondary" role="status"></span>
			</div>
		</div>

