/**
 * Videas' mark, the « v. », drawn inline so the editor needs no request for it.
 *
 * `VideasGlyph` is the bare letter and point in one colour, for the block's
 * icon; `VideasMark` is the letter on the brand's violet tile.
 */
import { SVG, Path, Rect } from '@wordpress/primitives';

export const BRAND_VIOLET = '#884aff';

const LETTER = 'M67.52 72.26h37.44l38.87 119.58h.65l37.96-119.58h35.5l-55.71 155.47h-38.87z';

export function VideasGlyph( { color = BRAND_VIOLET } ) {
	return (
		<SVG xmlns="http://www.w3.org/2000/svg" viewBox="40 40 220 220" aria-hidden="true" focusable="false">
			<Path d={ LETTER } fill={ color } />
			<Rect x="200.8" y="187.2" width="31.67" height="40.54" fill={ color } />
		</SVG>
	);
}

export function VideasMark( { size = 28, className } ) {
	return (
		<SVG
			xmlns="http://www.w3.org/2000/svg"
			viewBox="0 0 300 300"
			width={ size }
			height={ size }
			className={ className }
			aria-hidden="true"
			focusable="false"
		>
			<Rect width="300" height="300" rx="66" fill={ BRAND_VIOLET } />
			<Path d={ LETTER } fill="#fff" />
			<Rect x="200.8" y="187.2" width="31.67" height="40.54" fill="#fff" />
		</SVG>
	);
}
