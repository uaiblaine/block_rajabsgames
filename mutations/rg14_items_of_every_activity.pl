# The claims of every game are looked for in every activity's record.
s~foreach \(\$gameitems\[\(int\)\$completion->cmid\] \?\? \[\] as \$itemid\)~foreach (array_merge(...array_values(\$gameitems)) as \$itemid)~;
