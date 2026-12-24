# Dropping the entry leaves the revision, so a slower build fills it again.
s~^        \$this->renew\(\);$~~m;
