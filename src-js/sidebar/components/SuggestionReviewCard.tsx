import { Button, Notice, Spinner, TextareaControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getWpPulseConfig } from '../../shared/config';
import { GearIcon, RefreshIcon, SparklesIcon } from '../../shared/icons';
import type { SuggestResponse, SuggestionType } from '../../shared/types';

export interface SuggestionReviewCardProps {
	suggestionType: SuggestionType;
	suggestion: SuggestResponse | null;
	isLoading: boolean;
	isApplying: boolean;
	errorMessage: string | null;
	onApply: ( draftValue: string ) => void;
	onRegenerate: () => void;
	onDismiss: () => void;
}

interface CharacterBudget {
	targetMax: number;
	minOk: number;
	maxOk: number;
	fieldLabel: string;
}

function getCharacterBudget( suggestionType: SuggestionType ): CharacterBudget {
	if ( suggestionType === 'set-excerpt' ) {
		return {
			targetMax: 155,
			minOk: 110,
			maxOk: 160,
			fieldLabel: __( 'Draft excerpt', 'wp-pulse' ),
		};
	}

	return {
		targetMax: 125,
		minOk: 1,
		maxOk: 125,
		fieldLabel: __( 'Draft alt text', 'wp-pulse' ),
	};
}

/**
 * Human-in-the-loop editable draft card for WordPress 7.0 Core AI Connector
 * and deterministic fallback suggestions (docs/DESIGN_SPEC.md Section 3.3E).
 */
export function SuggestionReviewCard( {
	suggestionType,
	suggestion,
	isLoading,
	isApplying,
	errorMessage,
	onApply,
	onRegenerate,
	onDismiss,
}: SuggestionReviewCardProps ) {
	const [ draft, setDraft ] = useState<string>( suggestion?.suggestion ?? '' );
	const { connectorsUrl } = getWpPulseConfig();
	const budget = getCharacterBudget( suggestionType );

	useEffect( () => {
		if ( suggestion ) {
			setDraft( suggestion.suggestion );
		}
	}, [ suggestion ] );

	if ( isLoading ) {
		return (
			<div className="wp-pulse-draft-card" aria-live="polite">
				<div className="wp-pulse-draft-card__loading">
					<Spinner />
					<span>{ __( 'Generating draft suggestion…', 'wp-pulse' ) }</span>
				</div>
			</div>
		);
	}

	if ( errorMessage ) {
		return (
			<div className="wp-pulse-draft-card">
				<Notice status="error" isDismissible={ false }>
					{ errorMessage }
				</Notice>
				<div className="wp-pulse-draft-card__actions">
					<Button
						variant="secondary"
						size="small"
						onClick={ onRegenerate }
					>
						{ __( 'Retry', 'wp-pulse' ) }
					</Button>
					<Button
						variant="tertiary"
						size="small"
						className="wp-pulse-draft-card__dismiss"
						onClick={ onDismiss }
					>
						{ __( 'Dismiss', 'wp-pulse' ) }
					</Button>
				</div>
			</div>
		);
	}

	if ( ! suggestion ) {
		return null;
	}

	const trimmedLength = draft.trim().length;
	const isWithinBounds =
		trimmedLength >= budget.minOk && trimmedLength <= budget.maxOk;
	const isAiSource = suggestion.source === 'ai-connector';

	return (
		<div className="wp-pulse-draft-card">
			<div className="wp-pulse-draft-card__header">
				{ isAiSource ? (
					<span className="wp-pulse-provenance-badge wp-pulse-provenance-badge--ai">
						<SparklesIcon size={ 12 } />
						<span>{ __( 'AI Connector', 'wp-pulse' ) }</span>
					</span>
				) : (
					<span className="wp-pulse-provenance-badge wp-pulse-provenance-badge--fallback">
						<GearIcon size={ 12 } />
						<span>{ __( 'Deterministic Fallback', 'wp-pulse' ) }</span>
					</span>
				) }
				<span
					className={ `wp-pulse-char-counter wp-pulse-tabular ${
						isWithinBounds ? 'is-ok' : 'is-warn'
					}` }
					aria-live="polite"
				>
					{ sprintf( '%1$d / %2$d', trimmedLength, budget.targetMax ) }
				</span>
			</div>

			{ ! isAiSource && (
				<p className="wp-pulse-draft-card__hint">
					{ __( 'Deterministic fallback. Connect an AI provider under', 'wp-pulse' ) }{ ' ' }
					{ connectorsUrl ? (
						<a
							href={ connectorsUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'Settings → Connectors', 'wp-pulse' ) }
						</a>
					) : (
						<span>{ __( 'Settings → Connectors', 'wp-pulse' ) }</span>
					) }{ ' ' }
					{ __( 'for AI suggestions.', 'wp-pulse' ) }
				</p>
			) }

			{ suggestion.rationale && (
				<p className="wp-pulse-draft-card__rationale">
					{ suggestion.rationale }
				</p>
			) }

			<TextareaControl
				label={ budget.fieldLabel }
				value={ draft }
				onChange={ setDraft }
				rows={ 3 }
				readOnly={ isApplying }
				__nextHasNoMarginBottom
			/>

			<div className="wp-pulse-draft-card__actions">
				<Button
					variant="primary"
					size="small"
					disabled={ trimmedLength === 0 || isApplying }
					isBusy={ isApplying }
					onClick={ () => onApply( draft.trim() ) }
				>
					{ isApplying
						? __( 'Applying…', 'wp-pulse' )
						: __( 'Apply Fix', 'wp-pulse' ) }
				</Button>
				<Button
					variant="tertiary"
					size="small"
					label={ __( 'Regenerate suggestion', 'wp-pulse' ) }
					icon={ <RefreshIcon size={ 14 } /> }
					disabled={ isApplying }
					onClick={ onRegenerate }
				/>
				<Button
					variant="tertiary"
					size="small"
					className="wp-pulse-draft-card__dismiss"
					disabled={ isApplying }
					onClick={ onDismiss }
				>
					{ __( 'Dismiss', 'wp-pulse' ) }
				</Button>
			</div>
		</div>
	);
}
