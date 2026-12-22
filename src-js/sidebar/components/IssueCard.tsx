import { Button } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { getApiErrorMessage, requestSuggestion } from '../../shared/api';
import {
	CATEGORY_LABELS,
	SEVERITY_LABELS,
	extractTargetHrefFromSelector,
} from '../../shared/formatters';
import {
	AlertTriangleIcon,
	ChevronDownIcon,
	ChevronUpIcon,
	CriticalCircleIcon,
	CrosshairIcon,
	InfoCircleIcon,
	SparklesIcon,
} from '../../shared/icons';
import type {
	AuditIssue,
	FixRequest,
	IssueSeverity,
	SuggestResponse,
} from '../../shared/types';
import { SuggestionReviewCard } from './SuggestionReviewCard';

export interface IssueCardProps {
	postId: number;
	issue: AuditIssue;
	blockClientId: string | null;
	defaultExpanded?: boolean;
	isApplyingFix: boolean;
	onSelectBlock: ( clientId: string ) => void;
	onApplyFix: (
		fixRequest: FixRequest,
		issue: AuditIssue,
		resolvedClientId: string | null
	) => Promise<boolean>;
}

function renderSeverityIcon( severity: IssueSeverity ) {
	if ( severity === 'critical' ) {
		return <CriticalCircleIcon size={ 12 } />;
	}
	if ( severity === 'warning' ) {
		return <AlertTriangleIcon size={ 12 } />;
	}
	return <InfoCircleIcon size={ 12 } />;
}

function getLocationCue( issue: AuditIssue ): string | null {
	if ( issue.fix_type === 'set-excerpt' || issue.suggestion_type === 'set-excerpt' ) {
		return __( 'Applies to: Post Excerpt', 'wp-pulse' );
	}
	if ( issue.rule === 'meta-completeness' ) {
		return __( 'Applies to: Post Settings', 'wp-pulse' );
	}
	if ( issue.target.block_name ) {
		return sprintf(
			/* translators: %s: Gutenberg block name such as core/image */
			__( 'Applies to: %s', 'wp-pulse' ),
			issue.target.block_name
		);
	}
	return null;
}

export function IssueCard( {
	postId,
	issue,
	blockClientId,
	defaultExpanded = false,
	isApplyingFix,
	onSelectBlock,
	onApplyFix,
}: IssueCardProps ) {
	const [ isExpanded, setIsExpanded ] = useState<boolean>( defaultExpanded );
	const [ isDraftOpen, setIsDraftOpen ] = useState<boolean>( false );
	const [ isSuggesting, setIsSuggesting ] = useState<boolean>( false );
	const [ suggestion, setSuggestion ] = useState<SuggestResponse | null>( null );
	const [ suggestError, setSuggestError ] = useState<string | null>( null );

	const suggestButtonRef = useRef<HTMLButtonElement | null>( null );

	const bodyId = `wp-pulse-issue-body-${ issue.id }`;
	const locationCue = getLocationCue( issue );

	const loadSuggestion = async () => {
		if ( ! issue.suggestion_type ) {
			return;
		}
		setIsDraftOpen( true );
		setIsSuggesting( true );
		setSuggestError( null );

		try {
			const target: { block_index?: number; attachment_id?: number } = {};
			if ( typeof issue.target.block_index === 'number' ) {
				target.block_index = issue.target.block_index;
			}
			if ( typeof issue.target.attachment_id === 'number' ) {
				target.attachment_id = issue.target.attachment_id;
			}

			const response = await requestSuggestion( postId, {
				suggestion_type: issue.suggestion_type,
				...( Object.keys( target ).length > 0 ? { target } : {} ),
			} );
			setSuggestion( response );
		} catch ( err ) {
			setSuggestError(
				getApiErrorMessage(
					err,
					__( 'Unable to generate a suggestion right now. Please try again.', 'wp-pulse' )
				)
			);
		} finally {
			setIsSuggesting( false );
		}
	};

	const handleDismissDraft = () => {
		setIsDraftOpen( false );
		setSuggestError( null );
		suggestButtonRef.current?.focus();
	};

	const handleApplySuggestedDraft = async ( draftValue: string ) => {
		if ( ! issue.suggestion_type ) {
			return;
		}

		let fixRequest: FixRequest;
		if ( issue.suggestion_type === 'set-excerpt' ) {
			fixRequest = {
				fix_type: 'set-excerpt',
				payload: {
					excerpt: draftValue,
				},
			};
		} else {
			const payload: {
				alt: string;
				block_index?: number;
				attachment_id?: number;
				sync_media_library?: boolean;
			} = {
				alt: draftValue,
				sync_media_library: false,
			};
			if ( typeof issue.target.block_index === 'number' ) {
				payload.block_index = issue.target.block_index;
			}
			if ( typeof issue.target.attachment_id === 'number' ) {
				payload.attachment_id = issue.target.attachment_id;
			}
			fixRequest = {
				fix_type: 'set-image-alt',
				payload,
			};
		}

		const succeeded = await onApplyFix( fixRequest, issue, blockClientId );
		if ( succeeded ) {
			setIsDraftOpen( false );
			setSuggestion( null );
		}
	};

	const handleDeterministicFix = async () => {
		if ( issue.fix_type !== 'add-link-noopener' ) {
			return;
		}
		const targetHref = extractTargetHrefFromSelector( issue.target.selector );
		const fixRequest: FixRequest = targetHref
			? { fix_type: 'add-link-noopener', payload: { target_href: targetHref } }
			: { fix_type: 'add-link-noopener' };

		await onApplyFix( fixRequest, issue, blockClientId );
	};

	const showDirectDeterministicButton =
		issue.fixable && ! issue.suggestible && issue.fix_type === 'add-link-noopener';
	const showSuggestButton = Boolean( issue.suggestible && issue.suggestion_type );

	return (
		<article
			className={ `wp-pulse-issue-card wp-pulse-issue-card--${ issue.severity }` }
		>
			<button
				type="button"
				className="wp-pulse-issue-card__trigger"
				aria-expanded={ isExpanded }
				aria-controls={ bodyId }
				onClick={ () => setIsExpanded( ( prev ) => ! prev ) }
			>
				<span className="wp-pulse-issue-card__meta">
					<span className="wp-pulse-issue-card__meta-left">
						<span
							className={ `wp-pulse-severity-badge wp-pulse-severity-badge--${ issue.severity }` }
						>
							{ renderSeverityIcon( issue.severity ) }
							<span>{ SEVERITY_LABELS[ issue.severity ] }</span>
						</span>
						<span className="wp-pulse-issue-card__category">
							{ CATEGORY_LABELS[ issue.category ] }
						</span>
					</span>
					<span className="wp-pulse-issue-card__chevron" aria-hidden="true">
						{ isExpanded ? (
							<ChevronUpIcon size={ 16 } />
						) : (
							<ChevronDownIcon size={ 16 } />
						) }
					</span>
				</span>
				<span className="wp-pulse-issue-card__message">{ issue.message }</span>
			</button>

			{ isExpanded && (
				<div id={ bodyId } className="wp-pulse-issue-card__body">
					<p className="wp-pulse-issue-card__recommendation">
						{ issue.recommendation }
					</p>

					{ blockClientId ? (
						<div className="wp-pulse-issue-card__locator">
							<Button
								variant="link"
								size="small"
								className="wp-pulse-focus-block-btn"
								onClick={ () => onSelectBlock( blockClientId ) }
							>
								<CrosshairIcon size={ 14 } />
								<span>{ __( 'Select block in editor', 'wp-pulse' ) }</span>
							</Button>
						</div>
					) : (
						locationCue && (
							<p className="wp-pulse-issue-card__location-cue">
								{ locationCue }
							</p>
						)
					) }

					{ ( showDirectDeterministicButton || showSuggestButton ) && (
						<div className="wp-pulse-issue-card__actions">
							{ showDirectDeterministicButton && (
								<Button
									variant="secondary"
									size="small"
									isBusy={ isApplyingFix }
									disabled={ isApplyingFix }
									onClick={ handleDeterministicFix }
								>
									{ isApplyingFix
										? __( 'Applying…', 'wp-pulse' )
										: __( 'Apply Fix', 'wp-pulse' ) }
								</Button>
							) }
							{ showSuggestButton && (
								<Button
									ref={ suggestButtonRef }
									variant="secondary"
									size="small"
									disabled={ isSuggesting || isApplyingFix }
									onClick={ loadSuggestion }
								>
									<SparklesIcon
										size={ 13 }
										className="wp-pulse-btn-icon"
									/>
									<span>{ __( 'Suggest Fix', 'wp-pulse' ) }</span>
								</Button>
							) }
						</div>
					) }

					{ isDraftOpen && issue.suggestion_type && (
						<SuggestionReviewCard
							suggestionType={ issue.suggestion_type }
							suggestion={ suggestion }
							isLoading={ isSuggesting }
							isApplying={ isApplyingFix }
							errorMessage={ suggestError }
							onApply={ handleApplySuggestedDraft }
							onRegenerate={ loadSuggestion }
							onDismiss={ handleDismissDraft }
						/>
					) }
				</div>
			) }
		</article>
	);
}
