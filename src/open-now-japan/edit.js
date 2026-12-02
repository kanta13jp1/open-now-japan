import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import './editor.scss';

export default function Edit( { attributes, setAttributes } ) {
	const { showWeeklyTable, showNextNotice, compact } = attributes;
	const blockProps = useBlockProps( { className: 'onj-editor-preview' } );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Display Settings', 'open-now-japan' ) }>
					<ToggleControl
						label={ __( 'Compact badge only', 'open-now-japan' ) }
						checked={ compact }
						onChange={ ( value ) =>
							setAttributes( { compact: value } )
						}
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Show weekly schedule table',
							'open-now-japan'
						) }
						checked={ showWeeklyTable }
						onChange={ ( value ) =>
							setAttributes( { showWeeklyTable: value } )
						}
						disabled={ compact }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __(
							'Show upcoming holiday notice',
							'open-now-japan'
						) }
						checked={ showNextNotice }
						onChange={ ( value ) =>
							setAttributes( { showNextNotice: value } )
						}
						disabled={ compact }
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<div className="onj-widget">
					<div className="onj-status-row">
						<span className="onj-badge onj-tone-open">
							<span className="onj-dot" aria-hidden="true" />
							<span>
								{ __(
									'Open Now (Live Preview)',
									'open-now-japan'
								) }
							</span>
						</span>
						<span className="onj-detail">
							{ __(
								'Configured in Settings > Open Now Japan',
								'open-now-japan'
							) }
						</span>
					</div>
					{ ! compact && showNextNotice && (
						<p className="onj-notice">
							{ __(
								'Upcoming Japanese holiday / special closure notice renders here.',
								'open-now-japan'
							) }
						</p>
					) }
					{ ! compact && showWeeklyTable && (
						<p className="onj-editor-note">
							{ __(
								'Weekly schedule table renders on the front end.',
								'open-now-japan'
							) }
						</p>
					) }
				</div>
			</div>
		</>
	);
}
