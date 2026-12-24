# Groups are compared by the integer part of their difference.
s~return \(float\)\$b->totalxp <=> \(float\)\$a->totalxp;~return (int)(\$b->totalxp - \$a->totalxp);~;
