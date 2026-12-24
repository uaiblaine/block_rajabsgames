# Claims are read from the first entry, whichever interaction it is of.
s~ && isset\(\$entry\['id'\]\) && \(int\)\$entry\['id'\] === \$itemid~~;
