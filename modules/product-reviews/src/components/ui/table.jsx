/**
 * Table — matches StoreSuite `.my-storesuite-tbl .storesuite-list-table`
 * (uppercase 600 headers, 10px cell padding, row borders).
 */
/* global ResizeObserver */
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { cn } from '../../lib/utils';

function Table( { className, containerClassName, scrollLabel, ...props } ) {
	const containerRef = useRef( null );
	const hintId = useId();
	const [ overflowing, setOverflowing ] = useState( false );

	useEffect( () => {
		if ( ! scrollLabel ) {
			return;
		}

		const container = containerRef.current;
		const checkOverflow = () =>
			setOverflowing( container.scrollWidth > container.clientWidth );
		const observer = new ResizeObserver( checkOverflow );

		checkOverflow();
		observer.observe( container );
		observer.observe( container.firstElementChild );
		return () => observer.disconnect();
	}, [ scrollLabel ] );

	const showScrollHint = scrollLabel && overflowing;

	return (
		<>
			{ showScrollHint && (
				<p id={ hintId } className="storesuite-reviews-scroll-hint">
					{ __(
						'Scroll horizontally to see all columns.',
						'storesuite'
					) }
				</p>
			) }
			<div
				ref={ containerRef }
				data-slot="table-container"
				role={ showScrollHint ? 'region' : undefined }
				aria-label={ showScrollHint ? scrollLabel : undefined }
				aria-describedby={ showScrollHint ? hintId : undefined }
				tabIndex={ showScrollHint ? 0 : undefined }
				className={ cn(
					'storesuite-table-responsive ss:w-full ss:border ss:border-border ss:bg-background',
					containerClassName
				) }
			>
				<table
					data-slot="table"
					className={ cn(
						'ss:w-full ss:border-collapse ss:bg-background ss:text-sm',
						className
					) }
					{ ...props }
				/>
			</div>
		</>
	);
}

function TableHeader( { className, ...props } ) {
	return (
		<thead className={ cn( 'ss:bg-background', className ) } { ...props } />
	);
}

function TableBody( { className, ...props } ) {
	return <tbody className={ className } { ...props } />;
}

function TableRow( { className, ...props } ) {
	return (
		<tr
			className={ cn(
				'ss:border-b ss:border-border ss:last:border-0',
				className
			) }
			{ ...props }
		/>
	);
}

function TableHead( { className, ...props } ) {
	return (
		<th
			className={ cn(
				// Bottom border lives on the cells (not the row): the header row
				// is the only child of <thead>, so TableRow's `last:border-0`
				// would otherwise strip its separator from the body.
				'ss:border-b ss:border-border ss:p-2.5 ss:text-left ss:text-xs ss:font-semibold ss:uppercase ss:tracking-wide ss:text-foreground',
				className
			) }
			{ ...props }
		/>
	);
}

function TableCell( { className, ...props } ) {
	return (
		<td
			className={ cn(
				'ss:p-2.5 ss:align-middle ss:text-muted-foreground',
				className
			) }
			{ ...props }
		/>
	);
}

export { Table, TableHeader, TableBody, TableRow, TableHead, TableCell };
