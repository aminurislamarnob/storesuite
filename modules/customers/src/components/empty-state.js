import config from '../config';

/**
 * The dashboard's empty-list block (`templates/not-found.php`), shown in
 * place of the directory table. Its illustration, with the Customers icon,
 * comes from `templates/not-found-image.php` through the config.
 *
 * @param {Object} props
 * @param {string} props.title       Heading.
 * @param {string} props.description One-line explanation.
 */
export default function EmptyState( { title, description } ) {
	return (
		<div className="storesuite-no-data-found">
			<div
				className="not-found-image"
				dangerouslySetInnerHTML={ { __html: config.emptyImage } }
			/>
			<h2>{ title }</h2>
			<p>{ description }</p>
		</div>
	);
}
