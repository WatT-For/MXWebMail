		<!-- Réponses types -->
		<div data-bind="visible: tab()==='responses'" style="display:none">
			<div class="d-flex justify-content-between mb-2">
				<h5><?= $t('settings.responses') ?></h5>
				<button class="btn btn-sm btn-primary" data-bind="click: () => editResponse(null)"><i class="fa-solid fa-plus"></i> <?= $t('common.add') ?></button>
			</div>
			<p class="text-muted small"><?= $t('settings.responses_help') ?></p>
			<table class="table table-hover table-sm align-middle">
				<tbody data-bind="foreach: responses">
					<tr>
						<td data-bind="text: name"></td>
						<td class="text-end">
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editResponse"><i class="fa-solid fa-pen"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteResponse"><i class="fa-solid fa-trash"></i></button>
						</td>
					</tr>
				</tbody>
			</table>
			<div class="card" data-bind="visible: editingResponse">
				<div class="card-body" data-bind="with: editingResponse">
					<input class="form-control form-control-sm mb-2" maxlength="100"
						data-bind="value: name, attr:{placeholder:'<?= $t('settings.responses_name') ?>'}">
					<textarea class="form-control" data-bind="signatureEditor: body"></textarea>
					<div class="mt-2">
						<button class="btn btn-primary btn-sm" data-bind="click: $parent.saveResponse"><?= $t('common.save') ?></button>
						<button class="btn btn-link btn-sm" data-bind="click: () => $parent.editingResponse(null)"><?= $t('common.cancel') ?></button>
					</div>
				</div>
			</div>
		</div>

