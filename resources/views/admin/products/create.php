<p class="adm-back"><a class="adm-link" href="<?= e(url('/admin/products')) ?>">‹ Danh sách sản phẩm</a></p>
<?= partial('admin/products/_form', ['p' => null, 'editing' => false, 'canEdit' => true, 'opts' => $opts, 'nextCode' => $nextCode]) ?>
