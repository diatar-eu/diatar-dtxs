<?php

require_once __DIR__ . '/catalog.php';
$booksCatalog = diatar_catalog();
if ($booksCatalog === null) {
    echo '<p>Az énektárak listája átmenetileg nem elérhető.</p>';
    return;
}

$escapeBook = static function (string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<div id="diatar-book-downloads">
<?php foreach (['dtx' => 'enektarak', 'dtz' => 'dtz'] as $kind => $directory): ?>
    <h2><?= strtoupper($kind) ?></h2>
    <ul>
    <?php foreach ($booksCatalog[$kind] as $entry): ?>
        <li><a href="/downloads/<?= $directory ?>/<?= rawurlencode($entry['name']) ?>"
               data-filename="<?= $escapeBook($entry['name']) ?>"><?= $escapeBook($entry['long_title'] ?? $entry['name']) ?></a></li>
    <?php endforeach; ?>
    </ul>
<?php endforeach; ?>
</div>
<script>
document.getElementById('diatar-book-downloads').addEventListener('click', async (event) => {
    const link = event.target.closest('a[data-filename]');
    if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    try {
        const response = await fetch(link.href, {credentials: 'omit'});
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const url = URL.createObjectURL(await response.blob());
        const download = document.createElement('a');
        download.href = url;
        download.download = link.dataset.filename;
        download.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch {
        window.location.assign(link.href);
    }
});
</script>
