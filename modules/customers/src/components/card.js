export default function Card( { title, children } ) {
	return (
		<section className="storesuite-card storesuite-card-with-header">
			<h3 className="storesuite-card-title">{ title }</h3>
			<div className="storesuite-card-content storesuite-crm-card-content">
				{ children }
			</div>
		</section>
	);
}
