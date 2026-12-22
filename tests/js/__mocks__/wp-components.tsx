import { forwardRef, type ReactNode } from 'react';

interface ButtonMockProps {
	children?: ReactNode;
	variant?: string;
	size?: string;
	isBusy?: boolean;
	disabled?: boolean;
	className?: string;
	label?: string;
	icon?: ReactNode;
	type?: 'button' | 'submit' | 'reset';
	onClick?: React.MouseEventHandler<HTMLButtonElement>;
	'aria-label'?: string;
	'aria-expanded'?: boolean;
	'aria-controls'?: string;
	'aria-pressed'?: boolean;
}

export const Button = forwardRef<HTMLButtonElement, ButtonMockProps>(
	function MockButton(
		{
			children,
			isBusy,
			disabled,
			className,
			label,
			icon,
			type = 'button',
			onClick,
			'aria-label': ariaLabel,
			'aria-expanded': ariaExpanded,
			'aria-controls': ariaControls,
			'aria-pressed': ariaPressed,
		},
		ref
	) {
		return (
			<button
				ref={ ref }
				type={ type }
				disabled={ Boolean( disabled ) }
				className={ className }
				aria-busy={ isBusy ? 'true' : undefined }
				aria-label={ ariaLabel ?? label }
				aria-expanded={ ariaExpanded }
				aria-controls={ ariaControls }
				aria-pressed={ ariaPressed }
				onClick={ onClick }
			>
				{ icon }
				{ children }
			</button>
		);
	}
);

interface NoticeMockProps {
	children?: ReactNode;
	status?: string;
	isDismissible?: boolean;
	onRemove?: () => void;
}

export function Notice( {
	children,
	status = 'info',
	isDismissible = true,
	onRemove,
}: NoticeMockProps ) {
	return (
		<div
			role={ status === 'error' ? 'alert' : 'status' }
			data-notice-status={ status }
			className={ `components-notice is-${ status }` }
		>
			<div>{ children }</div>
			{ isDismissible && onRemove && (
				<button type="button" onClick={ onRemove }>
					Dismiss notice
				</button>
			) }
		</div>
	);
}

export function Spinner() {
	return <span role="status" aria-label="Loading" className="components-spinner" />;
}

interface TextareaMockProps {
	label: string;
	value: string;
	onChange: ( value: string ) => void;
	rows?: number;
	readOnly?: boolean;
	disabled?: boolean;
}

export function TextareaControl( {
	label,
	value,
	onChange,
	rows = 3,
	readOnly,
	disabled,
}: TextareaMockProps ) {
	const id = `wp-pulse-textarea-${ label.toLowerCase().replace( /\s+/g, '-' ) }`;
	return (
		<div>
			<label htmlFor={ id }>{ label }</label>
			<textarea
				id={ id }
				rows={ rows }
				value={ value }
				readOnly={ readOnly }
				disabled={ disabled }
				onChange={ ( e ) => onChange( e.target.value ) }
			/>
		</div>
	);
}

interface ToggleMockProps {
	label: string;
	checked: boolean;
	onChange: ( checked: boolean ) => void;
	help?: string;
}

export function ToggleControl( { label, checked, onChange, help }: ToggleMockProps ) {
	const inputId = `mock-toggle-${ label.toLowerCase().replace( /\s+/g, '-' ) }`;
	return (
		<div>
			<input
				id={ inputId }
				type="checkbox"
				checked={ checked }
				onChange={ ( e ) => onChange( e.target.checked ) }
			/>
			<label htmlFor={ inputId }>{ label }</label>
			{ help && <span>{ help }</span> }
		</div>
	);
}

export function PanelBody( {
	title,
	children,
}: {
	title?: string;
	children?: ReactNode;
} ) {
	return (
		<section>
			{ title && <h3>{ title }</h3> }
			{ children }
		</section>
	);
}
