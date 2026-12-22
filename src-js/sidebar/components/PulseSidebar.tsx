import { speak } from '@wordpress/a11y';
import type { BlockInstance } from '@wordpress/blocks';
import { Button, Notice } from '@wordpress/components';
import { dispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	applyFix,
	fetchAuditReport,
	fetchPostRawContent,
	getApiErrorMessage,
	runAudit,
} from '../../shared/api';
import {
	CATEGORY_LABELS,
	formatIssueSummary,
	formatRelativeTime,
	getScoreBand,
} from '../../shared/formatters';
import { CheckCircleIcon, RefreshIcon } from '../../shared/icons';
import { ScoreRing } from '../../shared/ScoreRing';
import type { AuditIssue, AuditReport, FixRequest } from '../../shared/types';
import {
	resolveBlockClientId,
	scrollBlockIntoView,
} from '../utils/blockResolver';
import {
	CategoryFilterBar,
	type CategoryFilterValue,
} from './CategoryFilterBar';
import { CategorySubScores } from './CategorySubScores';
import { IssueCard } from './IssueCard';

interface EditorSelectState {
	postId: number | null;
	postType: string;
	restBase: string;
	isDirty: boolean;
	isSaving: boolean;
	blocks: BlockInstance[];
}

export function PulseSidebar() {
	const { postId, postType, restBase, isDirty, isSaving, blocks } =
		useSelect<EditorSelectState>(
			( select ) => {
				const editorStore = select( 'core/editor' ) as {
					getCurrentPostId?: () => number | null;
					getCurrentPostType?: () => string | null;
					isEditedPostDirty?: () => boolean;
					isSavingPost?: () => boolean;
					isAutosavingPost?: () => boolean;
				};
				const blockEditorStore = select( 'core/block-editor' ) as {
					getBlocks?: () => BlockInstance[];
				};
				const coreStore = select( 'core' ) as {
					getPostType?: (
						slug: string
					) => { rest_base?: string } | undefined;
				};

				const saving = Boolean(
					editorStore?.isSavingPost?.() && ! editorStore?.isAutosavingPost?.()
				);
				const resolvedPostType = editorStore?.getCurrentPostType?.() ?? 'post';
				const resolvedRestBase =
					coreStore?.getPostType?.( resolvedPostType )?.rest_base ??
					( resolvedPostType === 'page' ? 'pages' : 'posts' );

				return {
					postId: editorStore?.getCurrentPostId?.() ?? null,
					postType: resolvedPostType,
					restBase: resolvedRestBase,
					isDirty: Boolean( editorStore?.isEditedPostDirty?.() ),
					isSaving: saving,
					blocks: blockEditorStore?.getBlocks?.() ?? [],
				};
			},
			[]
		);

	const [ report, setReport ] = useState<AuditReport | null>( null );
	const [ isInitialLoading, setIsInitialLoading ] = useState<boolean>( true );
	const [ isRescanning, setIsRescanning ] = useState<boolean>( false );
	const [ activeCategory, setActiveCategory ] =
		useState<CategoryFilterValue>( 'all' );
	const [ applyingIssueId, setApplyingIssueId ] = useState<string | null>( null );
	const [ errorMessage, setErrorMessage ] = useState<string | null>( null );
	const [ successMessage, setSuccessMessage ] = useState<string | null>( null );
	const [ syncWarningMessage, setSyncWarningMessage ] = useState<string | null>(
		null
	);

	const wasSavingRef = useRef<boolean>( false );

	const loadReport = useCallback(
		async ( targetPostId: number, forceFresh: boolean ) => {
			if ( forceFresh ) {
				setIsRescanning( true );
			} else {
				setIsInitialLoading( true );
				speak( __( 'Running editorial health audit…', 'wp-pulse' ), 'polite' );
			}
			setErrorMessage( null );

			try {
				const nextReport = forceFresh
					? await runAudit( targetPostId )
					: await fetchAuditReport( targetPostId );
				setReport( nextReport );

				const band = getScoreBand( nextReport.score );
				if ( nextReport.issues.length === 0 ) {
					speak(
						sprintf(
							/* translators: %d: numeric score */
							__(
								'Editorial health score updated: %d out of 100. All checks passed.',
								'wp-pulse'
							),
							nextReport.score
						),
						'polite'
					);
				} else {
					speak(
						sprintf(
							/* translators: 1: numeric score, 2: band label, 3: issue count */
							_n(
								'Editorial health score updated: %1$d out of 100, %2$s. %3$d issue remaining.',
								'Editorial health score updated: %1$d out of 100, %2$s. %3$d issues remaining.',
								nextReport.issues.length,
								'wp-pulse'
							),
							nextReport.score,
							band.label,
							nextReport.issues.length
						),
						'polite'
					);
				}
			} catch ( err ) {
				const msg = getApiErrorMessage(
					err,
					__(
						'Unable to load editorial health audit. Please try again.',
						'wp-pulse'
					)
				);
				setErrorMessage( msg );
			} finally {
				setIsInitialLoading( false );
				setIsRescanning( false );
			}
		},
		[]
	);

	// Initial audit on post mount / switch.
	useEffect( () => {
		if ( ! postId || postId <= 0 ) {
			setIsInitialLoading( false );
			return;
		}
		void loadReport( postId, false );
	}, [ postId, loadReport ] );

	// Refresh automatically after manual post save finishes.
	useEffect( () => {
		if ( wasSavingRef.current && ! isSaving && postId && postId > 0 ) {
			void loadReport( postId, true );
		}
		wasSavingRef.current = isSaving;
	}, [ isSaving, postId, loadReport ] );

	const handleCategorySelect = (
		category: CategoryFilterValue,
		matchingCount: number
	) => {
		setActiveCategory( category );
		const label =
			category === 'all' ? __( 'total', 'wp-pulse' ) : CATEGORY_LABELS[ category ];
		speak(
			sprintf(
				/* translators: 1: count, 2: category label */
				_n(
					'Showing %1$d %2$s issue.',
					'Showing %1$d %2$s issues.',
					matchingCount,
					'wp-pulse'
				),
				matchingCount,
				label
			),
			'polite'
		);
	};

	const handleSelectBlock = useCallback( ( clientId: string ) => {
		const blockEditorDispatch = dispatch( 'core/block-editor' );
		blockEditorDispatch?.selectBlock?.( clientId );
		scrollBlockIntoView( clientId );
	}, [] );

	const handleApplyFix = useCallback(
		async (
			fixRequest: FixRequest,
			issue: AuditIssue,
			resolvedClientId: string | null
		): Promise<boolean> => {
			if ( ! postId ) {
				return false;
			}

			setApplyingIssueId( issue.id );
			setErrorMessage( null );
			setSuccessMessage( null );
			setSyncWarningMessage( null );

			try {
				const response = await applyFix( postId, fixRequest );
				setReport( response.report );

				// Keep live Gutenberg editor state aligned after safe server-side mutation.
				if ( fixRequest.fix_type === 'set-excerpt' ) {
					dispatch( 'core/editor' )?.editPost?.( {
						excerpt: fixRequest.payload.excerpt,
					} );
				} else if (
					fixRequest.fix_type === 'set-image-alt' &&
					resolvedClientId
				) {
					dispatch( 'core/block-editor' )?.updateBlockAttributes?.(
						resolvedClientId,
						{ alt: fixRequest.payload.alt }
					);
				} else if ( fixRequest.fix_type === 'add-link-noopener' ) {
					dispatch( 'core' )?.invalidateResolution?.( 'getEntityRecord', [
						'postType',
						postType,
						postId,
					] );

					if ( isDirty ) {
						setSyncWarningMessage(
							__(
								'Link fix saved on the server, but you have unsaved local edits in the editor. Reload or reconcile before saving so local edits do not overwrite the rel="noopener noreferrer" update.',
								'wp-pulse'
							)
						);
					} else {
						try {
							const freshRawContent = await fetchPostRawContent(
								postId,
								restBase
							);
							if ( freshRawContent !== null ) {
								dispatch( 'core/editor' )?.editPost?.( {
									content: freshRawContent,
								} );
							}
						} catch {
							setSyncWarningMessage(
								__(
									'Link fix saved on the server. Reload the editor before saving again to keep the updated link attributes in sync.',
									'wp-pulse'
								)
							);
						}
					}
				}

				const feedback = sprintf(
					/* translators: %d: refreshed health score */
					__( 'Fix applied. Score updated to %d.', 'wp-pulse' ),
					response.report.score
				);
				setSuccessMessage( feedback );
				speak(
					sprintf(
						/* translators: %d: refreshed health score */
						__(
							'Fix applied. Health score updated to %d out of 100.',
							'wp-pulse'
						),
						response.report.score
					),
					'polite'
				);
				return true;
			} catch ( err ) {
				const msg = getApiErrorMessage(
					err,
					__( 'Unable to apply fix. Please try again.', 'wp-pulse' )
				);
				setErrorMessage( msg );
				return false;
			} finally {
				setApplyingIssueId( null );
			}
		},
		[ postId, postType, restBase, isDirty ]
	);

	const filteredIssues = useMemo( () => {
		if ( ! report ) {
			return [];
		}
		if ( activeCategory === 'all' ) {
			return report.issues;
		}
		return report.issues.filter(
			( issue ) => issue.category === activeCategory
		);
	}, [ report, activeCategory ] );

	if ( ! postId || postId <= 0 ) {
		return (
			<div className="wp-pulse-sidebar wp-pulse-sidebar__empty-post">
				<p>
					{ __(
						'Save this draft first to run a WP Pulse editorial health audit.',
						'wp-pulse'
					) }
				</p>
			</div>
		);
	}

	if ( isInitialLoading && ! report ) {
		return (
			<div className="wp-pulse-sidebar" aria-busy="true">
				<div className="wp-pulse-sidebar__header">
					<div className="wp-pulse-skeleton wp-pulse-skeleton--ring" />
					<div className="wp-pulse-sidebar__header-meta">
						<div className="wp-pulse-skeleton wp-pulse-skeleton--line" />
						<div className="wp-pulse-skeleton wp-pulse-skeleton--line-sm" />
					</div>
				</div>
				<div className="wp-pulse-sidebar__issues">
					<div className="wp-pulse-skeleton wp-pulse-skeleton--card" />
					<div className="wp-pulse-skeleton wp-pulse-skeleton--card" />
					<div className="wp-pulse-skeleton wp-pulse-skeleton--card" />
				</div>
			</div>
		);
	}

	const band = report ? getScoreBand( report.score ) : null;

	return (
		<div
			className={ `wp-pulse-sidebar${ isRescanning ? ' is-rescanning' : '' }` }
			aria-busy={ isRescanning }
		>
			{ successMessage && (
				<div className="wp-pulse-sidebar__notice">
					<Notice
						status="success"
						isDismissible
						onRemove={ () => setSuccessMessage( null ) }
					>
						{ successMessage }
					</Notice>
				</div>
			) }

			{ syncWarningMessage && (
				<div className="wp-pulse-sidebar__notice">
					<Notice
						status="warning"
						isDismissible
						onRemove={ () => setSyncWarningMessage( null ) }
					>
						{ syncWarningMessage }
					</Notice>
				</div>
			) }

			{ errorMessage && (
				<div className="wp-pulse-sidebar__notice">
					<Notice status="error" isDismissible={ false }>
						<p className="wp-pulse-sidebar__notice-text">{ errorMessage }</p>
						<Button
							variant="secondary"
							size="small"
							onClick={ () => void loadReport( postId, true ) }
						>
							{ __( 'Retry', 'wp-pulse' ) }
						</Button>
					</Notice>
				</div>
			) }

			{ report && band && (
				<>
					<section
						className="wp-pulse-sidebar__summary"
						aria-label={ __( 'Health score overview', 'wp-pulse' ) }
					>
						<div className="wp-pulse-sidebar__header">
							<ScoreRing score={ report.score } size={ 64 } />
							<div className="wp-pulse-sidebar__header-meta">
								<span
									className="wp-pulse-sidebar__band-label"
									style={ { color: band.textVar } }
								>
									{ band.label }
								</span>
								<span className="wp-pulse-sidebar__issue-summary">
									{ formatIssueSummary( report.issue_counts ) }
								</span>
								<div className="wp-pulse-sidebar__rescan">
									<Button
										variant="secondary"
										size="small"
										isBusy={ isRescanning }
										disabled={ isRescanning }
										icon={ <RefreshIcon size={ 14 } /> }
										onClick={ () => void loadReport( postId, true ) }
									>
										{ isRescanning
											? __( 'Scanning…', 'wp-pulse' )
											: __( 'Re-scan', 'wp-pulse' ) }
									</Button>
								</div>
							</div>
						</div>

						<CategorySubScores categoryScores={ report.category_scores } />

						{ isDirty && (
							<p className="wp-pulse-sidebar__dirty-hint">
								{ __(
									'Post has unsaved changes. Save or Re-scan to refresh.',
									'wp-pulse'
								) }
							</p>
						) }
					</section>

					{ report.issues.length === 0 ? (
						<div className="wp-pulse-sidebar__healthy-card">
							<CheckCircleIcon
								size={ 32 }
								style={ { color: 'var(--wp-pulse-healthy-stroke)' } }
							/>
							<h3 className="wp-pulse-sidebar__healthy-title">
								{ __( 'All checks passed', 'wp-pulse' ) }
							</h3>
							<p className="wp-pulse-sidebar__healthy-body">
								{ __(
									'No accessibility, SEO, performance, or editorial issues detected.',
									'wp-pulse'
								) }
							</p>
							<p className="wp-pulse-sidebar__timestamp">
								{ sprintf(
									/* translators: %s: relative time string */
									__( 'Last audited %s', 'wp-pulse' ),
									formatRelativeTime( report.audited_at )
								) }
							</p>
						</div>
					) : (
						<>
							<CategoryFilterBar
								issues={ report.issues }
								activeCategory={ activeCategory }
								onSelectCategory={ handleCategorySelect }
							/>

							<div className="wp-pulse-sidebar__issues">
								{ filteredIssues.length === 0 ? (
									<div className="wp-pulse-sidebar__empty-filter">
										<p>
											{ sprintf(
												/* translators: %s: category label */
												__( 'No %s issues found.', 'wp-pulse' ),
												activeCategory === 'all'
													? ''
													: CATEGORY_LABELS[ activeCategory ]
											) }
										</p>
										<Button
											variant="link"
											onClick={ () =>
												handleCategorySelect(
													'all',
													report.issues.length
												)
											}
										>
											{ __( 'Show all issues', 'wp-pulse' ) }
										</Button>
									</div>
								) : (
									filteredIssues.map( ( issue, index ) => {
										const clientId = resolveBlockClientId(
											blocks,
											issue.target
										);
										return (
											<IssueCard
												key={ issue.id }
												postId={ postId }
												issue={ issue }
												blockClientId={ clientId }
												defaultExpanded={ index === 0 }
												isApplyingFix={
													applyingIssueId === issue.id
												}
												onSelectBlock={ handleSelectBlock }
												onApplyFix={ handleApplyFix }
											/>
										);
									} )
								) }
							</div>
						</>
					) }
				</>
			) }
		</div>
	);
}
