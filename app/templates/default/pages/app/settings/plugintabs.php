		<!-- Onglets plugins (settings.tabs.*) -->
		<!-- ko foreach: pluginTabs -->
		<div data-bind="visible: $parent.tab() === $data.id, pluginMount: $data" style="display:none"></div>
		<!-- /ko -->

