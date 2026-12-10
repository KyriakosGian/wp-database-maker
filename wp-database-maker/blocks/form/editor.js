/**
 * Gutenberg Block Editor script for `wpdm/form` (API v3, zero-build).
 */
(function (wp) {
	'use strict';

	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, Placeholder, Spinner } = wp.components;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;
	const apiFetch = wp.apiFetch;

	registerBlockType('wpdm/form', {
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
						{ title: __('Form Settings', 'wpdm'), initialOpen: true },
						el(SelectControl, {
							label: __('Target Table', 'wpdm'),
							value: attributes.table,
							options: options,
							onChange: function (val) {
								setAttributes({ table: val });
							},
						})
					)
				),
				el(
					'div',
					blockProps,
					loading
						? el(Placeholder, { icon: 'feedback', label: __('Database Maker Form', 'wpdm') }, el(Spinner))
						: !attributes.table
							? el(
									Placeholder,
									{
										icon: 'feedback',
										label: __('Database Maker Form', 'wpdm'),
										instructions: __('Choose a custom table to display its public submission form.', 'wpdm'),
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
									block: 'wpdm/form',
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
