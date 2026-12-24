# A corrected image has the name of the one it replaces.
s~substr\(\$file->get_contenthash\(\), 0, 12\)~'image'~;
