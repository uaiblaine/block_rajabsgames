# An item whose badges are worth no XP is not tracked.
s~if \(!empty\(\$positions\)\) \{~if (!empty(\$positions) && \$data->xp > 0) {~;
