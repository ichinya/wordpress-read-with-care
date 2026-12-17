( function ( blocks, blockEditor, element ) {
    blocks.registerBlockType( 'read-with-care/withdraw', {
        edit: function () {
            return element.createElement(
                'div', blockEditor.useBlockProps( { className: 'wp-block-button' } ),
                element.createElement( 'span', { className: 'wp-block-button__link wp-element-button' }, window.readWithCareWithdraw.label )
            );
        },
        save: function () { return null; }
    } );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.element );
