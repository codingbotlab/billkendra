<?php

use Config\OSPOS;

?>

            </div>
        </div>

        <div id="footer">
            <div class="jumbotron push-spaces">
                <strong>
                    <?= lang('Common.copyrights', [date('Y')]) ?> -
                    <a href="https://billkendra.com" target="_blank" rel="noopener">BillKendra</a> -
                    Billing engine powered by <a href="https://opensourcepos.org" target="_blank" rel="noopener">Open Source POS</a> -
                    <?= esc(config('App')->application_version) ?>
                    (<a target="_blank" rel="noopener" href="https://github.com/opensourcepos/opensourcepos/commit/<?= esc(config(OSPOS::class)->commit_sha1) ?>"><?= esc(substr(config(OSPOS::class)->commit_sha1, 0, 6)); ?></a>)
                </strong>.
            </div>
        </div>
    </body>
</html>