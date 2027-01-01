# Slider product selection

1. Back up the database. Ensure the existing `slider.link_url` migration has been applied, then run `database/slider-product-id.sql` in the application database.
2. Deploy the updated project files.
3. Open Admin → Sliders and create or edit a slider. Choose an active product and save.
4. Clicking the banner opens `product-detail.php?id=PRODUCT_ID`. A selected active product takes priority over the optional Link field. If no active product is linked, the validated Link field is used when present.

The product selector lists active products. If a linked product is deactivated, select another product or clear the selection before saving the slider. Deleting a product sets the slider's product ID to NULL.
