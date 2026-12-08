<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal, dependency-free reader for MaxMind DB (.mmdb) files such as
 * GeoLite2-Country, DB-IP Lite or IP2Location LITE in MMDB format.
 *
 * Only what a country lookup needs is implemented: the binary search tree
 * (24/28/32-bit records, IPv4 and IPv6 trees) and the data-section decoder.
 * Lookups read the file with fseek/fread, so the database is never loaded
 * into memory as a whole.
 *
 * Format reference: https://maxmind.github.io/MaxMind-DB/
 */
final class Mmdb_Reader {

    private const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";

    /** @var resource|null */
    private $handle = null;

    private int $file_size = 0;
    private int $node_count = 0;
    private int $record_size = 0;
    private int $ip_version = 0;
    private int $node_byte_size = 0;
    private int $search_tree_size = 0;
    private int $data_section_start = 0;
    private ?int $ipv4_start_node = null;

    /** @var array<string,mixed> */
    private array $metadata = [];

    /**
     * @throws \RuntimeException When the file cannot be opened or is not a valid MMDB file.
     */
    public function __construct( string $path ) {
        if ( ! is_readable( $path ) || ! is_file( $path ) ) {
            throw new \RuntimeException( 'MMDB file is not readable.' );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Random-access binary reads; WP_Filesystem has no seek API.
        $handle = fopen( $path, 'rb' );
        if ( false === $handle ) {
            throw new \RuntimeException( 'MMDB file could not be opened.' );
        }

        $this->handle    = $handle;
        $this->file_size = (int) filesize( $path );
        $this->load_metadata();
    }

    public function __destruct() {
        if ( is_resource( $this->handle ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with fopen above.
            fclose( $this->handle );
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function get_metadata(): array {
        return $this->metadata;
    }

    /**
     * Look up the record for an IP address. Returns null when the address is not in the database.
     *
     * @return mixed
     */
    public function get( string $ip ) {
        $packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input simply returns null.
        if ( false === $packed || null === $packed ) {
            return null;
        }

        $bit_count = strlen( $packed ) * 8;
        if ( $bit_count === 128 && $this->ip_version === 4 ) {
            return null;
        }

        $node = ( $bit_count === 32 && $this->ip_version === 6 ) ? $this->get_ipv4_start_node() : 0;
        $bytes = array_values( (array) unpack( 'C*', $packed ) );

        for ( $i = 0; $i < $bit_count && $node < $this->node_count; $i++ ) {
            $bit  = 1 & ( $bytes[ $i >> 3 ] >> ( 7 - ( $i % 8 ) ) );
            $node = $this->read_node( $node, $bit );
        }

        if ( $node === $this->node_count ) {
            return null;
        }

        if ( $node > $this->node_count ) {
            $offset = $this->search_tree_size + ( $node - $this->node_count );
            if ( $offset >= $this->file_size ) {
                return null;
            }

            [ $value ] = $this->decode( $offset - $this->data_section_start, $this->data_section_start );
            return $value;
        }

        return null;
    }

    /**
     * Convenience wrapper returning the two-letter country code for an IP, or ''.
     */
    public function get_country_code( string $ip ): string {
        $record = $this->get( $ip );
        if ( ! is_array( $record ) ) {
            return '';
        }

        foreach ( [ 'country', 'registered_country' ] as $key ) {
            if ( isset( $record[ $key ]['iso_code'] ) && is_string( $record[ $key ]['iso_code'] ) ) {
                return strtoupper( $record[ $key ]['iso_code'] );
            }
        }

        // IP2Location-style flat records.
        if ( isset( $record['country_short'] ) && is_string( $record['country_short'] ) ) {
            return strtoupper( $record['country_short'] );
        }

        return '';
    }

    private function get_ipv4_start_node(): int {
        if ( null !== $this->ipv4_start_node ) {
            return $this->ipv4_start_node;
        }

        // IPv4 addresses live under ::/96 in an IPv6 tree: follow 96 zero bits.
        $node = 0;
        for ( $i = 0; $i < 96 && $node < $this->node_count; $i++ ) {
            $node = $this->read_node( $node, 0 );
        }

        $this->ipv4_start_node = $node;
        return $node;
    }

    private function read_node( int $node, int $index ): int {
        $base = $node * $this->node_byte_size;

        switch ( $this->record_size ) {
            case 24:
                $bytes = $this->read( $base + $index * 3, 3 );
                return ( ord( $bytes[0] ) << 16 ) | ( ord( $bytes[1] ) << 8 ) | ord( $bytes[2] );

            case 28:
                $bytes = $this->read( $base, 7 );
                if ( 0 === $index ) {
                    return ( ( ord( $bytes[3] ) & 0xF0 ) << 20 ) | ( ord( $bytes[0] ) << 16 ) | ( ord( $bytes[1] ) << 8 ) | ord( $bytes[2] );
                }
                return ( ( ord( $bytes[3] ) & 0x0F ) << 24 ) | ( ord( $bytes[4] ) << 16 ) | ( ord( $bytes[5] ) << 8 ) | ord( $bytes[6] );

            case 32:
                $bytes = $this->read( $base + $index * 4, 4 );
                $value = unpack( 'N', $bytes );
                return (int) ( is_array( $value ) ? $value[1] : 0 );
        }

        throw new \RuntimeException( 'Unsupported MMDB record size.' );
    }

    private function read( int $offset, int $length ): string {
        if ( $length <= 0 ) {
            return '';
        }

        if ( $offset < 0 || $offset + $length > $this->file_size ) {
            throw new \RuntimeException( 'MMDB read out of bounds.' );
        }

        fseek( $this->handle, $offset );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Random-access binary read.
        $data = fread( $this->handle, $length );
        if ( false === $data || strlen( $data ) !== $length ) {
            throw new \RuntimeException( 'MMDB read failed.' );
        }

        return $data;
    }

    private function load_metadata(): void {
        $tail_size = min( $this->file_size, 128 * 1024 );
        $tail      = $this->read( $this->file_size - $tail_size, $tail_size );
        $position  = strrpos( $tail, self::METADATA_MARKER );
        if ( false === $position ) {
            throw new \RuntimeException( 'MMDB metadata not found.' );
        }

        $metadata_start = $this->file_size - $tail_size + $position + strlen( self::METADATA_MARKER );
        [ $metadata ]   = $this->decode( 0, $metadata_start );
        if ( ! is_array( $metadata ) ) {
            throw new \RuntimeException( 'MMDB metadata is invalid.' );
        }

        $this->metadata    = $metadata;
        $this->node_count  = (int) ( $metadata['node_count'] ?? 0 );
        $this->record_size = (int) ( $metadata['record_size'] ?? 0 );
        $this->ip_version  = (int) ( $metadata['ip_version'] ?? 0 );

        if ( $this->node_count <= 0 || ! in_array( $this->record_size, [ 24, 28, 32 ], true ) || ! in_array( $this->ip_version, [ 4, 6 ], true ) ) {
            throw new \RuntimeException( 'MMDB metadata is unsupported.' );
        }

        $this->node_byte_size     = (int) ( $this->record_size * 2 / 8 );
        $this->search_tree_size   = $this->node_count * $this->node_byte_size;
        $this->data_section_start = $this->search_tree_size + 16;
    }

    /**
     * Decode one value.
     *
     * @param int $offset         Offset relative to $section_start.
     * @param int $section_start  Absolute file offset that pointers are relative to.
     * @return array{0:mixed,1:int} Value and the next offset (relative to $section_start).
     */
    private function decode( int $offset, int $section_start, int $depth = 0 ): array {
        if ( $depth > 64 ) {
            throw new \RuntimeException( 'MMDB data nesting too deep.' );
        }

        $control = ord( $this->read( $section_start + $offset, 1 ) );
        $offset++;
        $type = $control >> 5;

        if ( 1 === $type ) {
            [ $pointer, $offset ] = $this->decode_pointer( $control, $offset, $section_start );
            [ $value ]            = $this->decode( $pointer, $section_start, $depth + 1 );
            return [ $value, $offset ];
        }

        if ( 0 === $type ) {
            $type = 7 + ord( $this->read( $section_start + $offset, 1 ) );
            $offset++;
        }

        $size = $control & 0x1F;
        if ( $size >= 29 ) {
            $extra = $size - 28;
            $bytes = $this->read( $section_start + $offset, $extra );
            $offset += $extra;
            $number = 0;
            for ( $i = 0; $i < $extra; $i++ ) {
                $number = ( $number << 8 ) | ord( $bytes[ $i ] );
            }
            $size = 29 === $size ? 29 + $number : ( 30 === $size ? 285 + $number : 65821 + $number );
        }

        switch ( $type ) {
            case 2: // UTF-8 string.
                return [ $this->read( $section_start + $offset, $size ), $offset + $size ];

            case 3: // Double.
                $value = unpack( 'E', $this->read( $section_start + $offset, 8 ) );
                return [ is_array( $value ) ? (float) $value[1] : 0.0, $offset + 8 ];

            case 4: // Bytes.
                return [ $this->read( $section_start + $offset, $size ), $offset + $size ];

            case 5: // uint16.
            case 6: // uint32.
            case 9: // uint64.
            case 10: // uint128.
                return [ $this->decode_uint( $this->read( $section_start + $offset, $size ) ), $offset + $size ];

            case 7: // Map.
                $map = [];
                for ( $i = 0; $i < $size; $i++ ) {
                    [ $key, $offset ]   = $this->decode( $offset, $section_start, $depth + 1 );
                    [ $value, $offset ] = $this->decode( $offset, $section_start, $depth + 1 );
                    $map[ (string) $key ] = $value;
                }
                return [ $map, $offset ];

            case 8: // int32.
                $bytes = str_pad( $this->read( $section_start + $offset, $size ), 4, "\x00", STR_PAD_LEFT );
                $value = unpack( 'N', $bytes );
                $value = is_array( $value ) ? (int) $value[1] : 0;
                if ( $value >= 0x80000000 ) {
                    $value -= 0x100000000;
                }
                return [ $value, $offset + $size ];

            case 11: // Array.
                $list = [];
                for ( $i = 0; $i < $size; $i++ ) {
                    [ $value, $offset ] = $this->decode( $offset, $section_start, $depth + 1 );
                    $list[] = $value;
                }
                return [ $list, $offset ];

            case 14: // Boolean (value is stored in the size field).
                return [ 0 !== $size, $offset ];

            case 15: // Float.
                $value = unpack( 'G', $this->read( $section_start + $offset, 4 ) );
                return [ is_array( $value ) ? (float) $value[1] : 0.0, $offset + 4 ];

            case 12: // Data cache container.
            case 13: // End marker.
                return [ null, $offset ];
        }

        throw new \RuntimeException( 'Unknown MMDB data type.' );
    }

    /**
     * @return array{0:int,1:int}
     */
    private function decode_pointer( int $control, int $offset, int $section_start ): array {
        $size  = ( ( $control >> 3 ) & 0x3 ) + 1;
        $bytes = $this->read( $section_start + $offset, $size );
        $offset += $size;

        $value = 0;
        for ( $i = 0; $i < $size; $i++ ) {
            $value = ( $value << 8 ) | ord( $bytes[ $i ] );
        }

        switch ( $size ) {
            case 1:
                $pointer = ( ( $control & 0x7 ) << 8 ) | $value;
                break;
            case 2:
                $pointer = ( ( ( $control & 0x7 ) << 16 ) | $value ) + 2048;
                break;
            case 3:
                $pointer = ( ( ( $control & 0x7 ) << 24 ) | $value ) + 526336;
                break;
            default:
                $pointer = $value;
                break;
        }

        return [ $pointer, $offset ];
    }

    /**
     * @return int|string Integers that do not fit PHP_INT_MAX are returned as decimal strings.
     */
    private function decode_uint( string $bytes ) {
        $length = strlen( $bytes );
        if ( $length === 0 ) {
            return 0;
        }

        if ( $length <= 7 ) {
            $value = 0;
            for ( $i = 0; $i < $length; $i++ ) {
                $value = ( $value << 8 ) | ord( $bytes[ $i ] );
            }
            return $value;
        }

        // Large values (uint64/uint128) are irrelevant for country lookups; return hex.
        return '0x' . bin2hex( $bytes );
    }
}
