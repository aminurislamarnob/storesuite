/**
 * Tabs — Radix tabs styled as pills that wrap on narrow screens. The
 * selected tab takes the primary colour.
 */
import { forwardRef } from '@wordpress/element';
import * as TabsPrimitive from '@radix-ui/react-tabs';
import { cn } from '../../lib/utils';

const Tabs = TabsPrimitive.Root;

const TabsList = forwardRef( ( { className, ...props }, ref ) => (
	<TabsPrimitive.List
		ref={ ref }
		data-slot="tabs-list"
		className={ cn( 'ss:flex ss:flex-wrap ss:gap-2', className ) }
		{ ...props }
	/>
) );

const TabsTrigger = forwardRef( ( { className, ...props }, ref ) => (
	<TabsPrimitive.Trigger
		ref={ ref }
		data-slot="tabs-trigger"
		className={ cn(
			'ss:group ss:inline-flex ss:h-9 ss:items-center ss:gap-2 ss:whitespace-nowrap ss:rounded-md ss:border ss:border-input ss:bg-background ss:px-3 ss:text-sm ss:font-medium ss:text-muted-foreground ss:transition-colors ss:hover:bg-muted ss:hover:text-foreground ss:focus-visible:outline-2 ss:focus-visible:outline-offset-2 ss:focus-visible:outline-primary ss:data-[state=active]:border-primary ss:data-[state=active]:bg-primary ss:data-[state=active]:text-primary-foreground',
			className
		) }
		{ ...props }
	/>
) );

const TabsContent = forwardRef( ( { className, ...props }, ref ) => (
	<TabsPrimitive.Content
		ref={ ref }
		data-slot="tabs-content"
		className={ cn( 'ss:outline-none', className ) }
		{ ...props }
	/>
) );

export { Tabs, TabsList, TabsTrigger, TabsContent };
