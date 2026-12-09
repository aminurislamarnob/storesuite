import config from '../config';

/**
 * The dashboard's empty-list block (`templates/not-found.php`), shown in
 * place of a list's table. Its illustration, with the icon of the list,
 * comes from `templates/not-found-image.php` through the config.
 *
 * @param {Object} props
 * @param {string} props.image       Which list's illustration: `employees` or `activity`.
 * @param {string} props.title       Heading.
 * @param {string} props.description One-line explanation.
 */
export default function EmptyState( { image, title, description } ) {
	return (
		<div className="storesuite-no-data-found">
			<div
				className="not-found-image"
				dangerouslySetInnerHTML={ {
					__html: config.emptyImages?.[ image ] || '',
				} }
			/>
			<h2>{ title }</h2>
			<p>{ description }</p>
		</div>
	);
}
