<!-- Template générique de champ de réglage (piloté par AdminController::settingsSchema()) -->
<!-- Rendu d'un champ de schéma (sections admin, réglages utilisateur,
     modales plugin/thème) - l'union des types sert partout ; les colonnes
     label/champ viennent de field.labelCol/fieldCol (modale : col-4/8,
     onglets : col-md-4/8). -->
<script type="text/html" id="fields-tpl">
	<div class="col-12 col-xxl-6">
		<div class="row align-items-center mb-2">
			<label data-bind="css: labelCol + ' col-form-label col-form-label-sm'">
				<span data-bind="text: $root.t(label)"></span>
				<i class="fa-regular fa-circle-question help-icon" tabindex="0"
					data-bind="visible: help, tooltip: help"></i>
			</label>
			<div data-bind="css: fieldCol">
				<!-- ko if: type === 'string' || type === 'integer' || type === 'number' -->
				<input class="form-control form-control-sm"
					data-bind="value: value, attr: { type: type === 'integer' || type === 'number' ? 'number' : 'text' }">
				<!-- /ko -->
				<!-- ko if: type === 'text' -->
				<textarea class="form-control form-control-sm" rows="3" data-bind="value: value"></textarea>
				<!-- /ko -->
				<!-- ko if: type === 'password' -->
				<input class="form-control form-control-sm" type="password" autocomplete="new-password"
					data-bind="value: value">
				<!-- /ko -->
				<!-- ko if: type === 'enum' -->
				<select class="form-select form-select-sm" data-bind="value: value, valueAllowUnset: true, foreach: optionsList">
					<option data-bind="value: $data[0], text: $root.t($data[1])"></option>
				</select>
				<!-- /ko -->
				<!-- ko if: type === 'color' -->
				<div class="ko-flex gap-2">
					<input type="color" class="form-control form-control-color" data-bind="value: value">
					<input class="form-control form-control-sm" placeholder="#RRGGBB" data-bind="value: value">
				</div>
				<!-- /ko -->
				<!-- ko if: type === 'bool' -->
				<div class="form-check">
					<input class="form-check-input" type="checkbox" data-bind="checked: value">
				</div>
				<!-- /ko -->
				<!-- ko if: type === 'list' -->
				<div class="border rounded p-2">
					<div data-bind="foreach: value">
						<div class="d-flex gap-2 mb-1">
							<input class="form-control form-control-sm" data-bind="value: $data">
							<button class="btn btn-sm btn-icon btn-outline-danger" type="button"
								data-bind="click: () => $parent.removeItem($data)">
								<i class="fa-solid fa-xmark"></i>
							</button>
						</div>
					</div>
					<button class="btn btn-sm btn-outline-secondary" type="button" data-bind="click: addItem">
						<i class="fa-solid fa-plus"></i> <span data-bind="text: $root.t('common.add')"></span>
					</button>
				</div>
				<!-- /ko -->
			</div>
		</div>
	</div>
</script>
