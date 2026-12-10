/**
 * Gutenberg Block Editor script for `wpdm/table` (API v3, zero-build).
 */
(function (wp) {
	'use strict';

	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, RangeControl, ToggleControl, Placeholder, Spinner } = wp.components;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;
	const apiFetch = wp.apiFetch;

	registerBlockType('wpdm/table', {
		edit: function (props) {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps();
			const [tables, setTables] = useState([]);
			const [loading, setLoading] = useState(true);

			useEffect(function () {
				let active = true;
				apiFetch({ path: '/wpdm/v1/tables' })
					.then(function (data) {
						if (active && Array.isArray(data)) {
							setTables(data);
						}
					})
					.catch(function () {
						if (active) {
							setTables([]);
						}
					})
					.finally(function () {
						if (active) {
							setLoading(false);
						}
					});

				return function () {
					active = false;
				};
			}, []);

			const options = [
				{ label: __('— Select a table —', 'wpdm'), value: '' },
				...tables.map(function (t) {
					return {
						label: t.label + ' (' + t.slug + ')',
						value: t.slug,
					};
				}),
			];

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Table Settings', 'wpdm'), initialOpen: true },
						el(SelectControl, {
							label: __('Custom Table', 'wpdm'),
							value: attributes.table,
							options: options,
							onChange: function (val) {
								setAttributes({ table: val });
							},
						}),
						el(RangeControl, {
							label: __('Records per page', 'wpdm'),
							value: attributes.perPage || 10,
							min: 1,
							max: 100,
							onChange: function (val) {
								setAttributes({ perPage: val });
							},
						}),
						el(ToggleControl, {
							label: __('Live interactive search & pagination', 'wpdm'),
							help: __('Uses WordPress Interactivity API for smooth updates without full page reloads.', 'wpdm'),
							checked: attributes.interactive !== false,
							onChange: function (val) {
								setAttributes({ interactive: val });
							},
						})
					)
				),
				el(
					'div',
					blockProps,
					loading
						? el(Placeholder, { icon: 'database-view', label: __('Database Maker Table', 'wpdm') }, el(Spinner))
						: !attributes.table
							? el(
									Placeholder,
									{
										icon: 'database-view',
										label: __('Database Maker Table', 'wpdm'),
										instructions: __('Choose a custom table to display on this page.', 'wpdm'),
									},
									el(SelectControl, {
										label: __('Select Table', 'wpdm'),
										value: attributes.table,
										options: options,
										onChange: function (val) {
											setAttributes({ table: val });
										},
									})
								)
							: el(ServerSideRender, {
									block: 'wpdm/table',
									attributes: attributes,
								})
				)
			);
		},
		save: function () {
			return null;
		},
	});
})(window.wp);
