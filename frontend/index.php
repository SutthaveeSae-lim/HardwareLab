<?php
// Redirect directory access (/frontend/) to the news landing page.
// Keeps /frontend/index.html accessible for the main app UI.
header('Location: news.html', true, 302);
exit;
