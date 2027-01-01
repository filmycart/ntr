# Slider links

1. Back up the database and run `database/slider-link-url.sql` in the application's database.
2. Deploy the updated files.
3. In Admin → Sliders, enter a Link when creating or editing a slider.

Links may be HTTP(S) URLs or local paths such as `product-detail.php?id=1`.
The field is optional. An empty or invalid stored link retains the existing Shop Now destination (`product-detail.php?id=3`).
The admin endpoint uses the existing Sliders view/manage permissions and admin CSRF token.
