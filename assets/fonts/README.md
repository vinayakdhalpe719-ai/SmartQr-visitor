# Self-hosted registration fonts

Latin WOFF2 subsets from Fontsource npm distributions. The workspace checked each tarball against the registry SHA-512 integrity metadata before extracting the font and its SIL Open Font License.

- Space Grotesk variable, @fontsource-variable/space-grotesk 5.3.1
- Manrope variable, @fontsource-variable/manrope 5.3.2
- IBM Plex Mono regular, @fontsource/ibm-plex-mono 5.3.2

The corresponding LICENSE files are included. Other scripts use system font fallback. Production serves these files locally without a package manager.
